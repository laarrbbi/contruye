<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The financials service (financials/), which runs the package's engine: the
 * one way the platform calculates a template. Every calculation carries the
 * legal parameters in force, so a change in the admin reaches every template
 * of every user the next time it is calculated; a user's inputs never carry
 * them. The service refuses any cell that is not an input of the template.
 *
 * Over HTTP to the service (financials/server.js), or, where no service can
 * stay up (the Vercel preview), one `node financials/cli.js` per calculation:
 * the same engine and the same answers.
 *
 * Each calculation has an id, sent to the service (X-Request-Id) and logged
 * with the template and the user wherever it fails, here and there. The
 * service's refusal of a value the student sent is said in the reader's
 * language, on the field it is about; anything else that fails is «not
 * available», with the time to try again.
 */
class TemplateEngine
{
    /** Seconds to wait before calculating again once the service is not available. */
    private const RETRY_AFTER = 30;

    public function __construct(
        private readonly LegalParameters $legal,
        private readonly ReferenceValues $reference,
    ) {}

    /**
     * The professional template (the Financials extra).
     *
     * @param  array<string, array<string, int|float|string>>  $inputs
     * @param  list<string>  $sheets  full sheets wanted back
     * @return array<string, mixed>
     */
    public function professional(array $inputs, array $sheets = []): array
    {
        return $this->post(ReferenceValues::PROFESSIONAL, '/calcular', [
            'datos' => (object) $this->reference->withDefaults(ReferenceValues::PROFESSIONAL, $inputs),
            'hojas' => array_values($sheets),
            // The 2002 tariffs the admin has brought up to date (the engine restores the rest).
            'tarifas' => (object) $this->reference->tariffsForEngine(),
        ]);
    }

    /**
     * One of the small templates of the course, by its number ('1' to '5'),
     * or the professional's «números gordos», by its id. The service applies
     * the legal parameters only to a template that has them.
     *
     * @param  array<string, array<string, int|float|string>>  $inputs
     * @return array<string, mixed>
     */
    public function small(int|string $key, array $inputs): array
    {
        return $this->post((string) $key, "/pequenas/{$key}/calcular", ['datos' => (object) $this->reference->withDefaults((string) $key, $inputs)]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $template, string $path, array $body): array
    {
        $body = [...$body, 'parametros' => $this->legal->forEngine()];
        $context = ['template' => $template, 'user' => Auth::id(), 'request' => (string) Str::uuid()];

        [$status, $json] = config('services.plantilla.transport') === 'process'
            ? $this->viaProcess($path, $body, $context)
            : $this->viaHttp($path, $body, $context);

        if ($status === 422) {
            $this->refused(is_array($json) ? $json : [], $context);
        }

        if ($status < 200 || $status >= 300 || ! is_array($json)) {
            Log::error('Financials service failed', [...$context, 'status' => $status, 'error' => is_array($json) ? ($json['error'] ?? null) : null]);
            $this->unavailable();
        }

        return $json;
    }

    /**
     * The service's refusal (422 { error, campo, celda?, hoja? }). A value the
     * student sent is theirs to change: said in their language, on its field.
     * Anything else the service refuses is the platform's own (the legal
     * parameters in force, the tariffs, the request itself): the student can
     * do nothing about it, so it is logged as an error and answered «not
     * available».
     *
     * @param  array<string, mixed>  $json
     * @param  array<string, mixed>  $context
     */
    private function refused(array $json, array $context): never
    {
        $context = [...$context, 'field' => $json['campo'] ?? null, 'error' => $json['error'] ?? null];
        $cell = is_string($json['celda'] ?? null) ? $json['celda'] : null;
        $sheet = is_string($json['hoja'] ?? null) ? $json['hoja'] : null;

        if (($json['campo'] ?? null) === 'datos') {
            // The platform's own check let it through: worth knowing.
            Log::warning('Financials service refused an input', $context);

            throw ValidationException::withMessages(['datos' => [$cell !== null
                ? __('The value of :cell is not valid.', ['cell' => $cell])
                : __('The inputs do not match the financial template.')]]);
        }

        if (($json['campo'] ?? null) === 'hojas' && $sheet !== null) {
            throw ValidationException::withMessages(['hojas' => [__('The financial template has no sheet :name.', ['name' => $sheet])]]);
        }

        Log::error('Financials service refused the platform\'s values', $context);
        $this->unavailable();
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: int, 1: mixed}
     */
    private function viaHttp(string $path, array $body, array $context): array
    {
        try {
            $response = Http::timeout(config('services.plantilla.timeout'))
                ->acceptJson()
                ->withHeaders(['X-Request-Id' => $context['request']])
                ->post(rtrim(config('services.plantilla.url'), '/').$path, $body);
        } catch (ConnectionException $e) {
            Log::error('Financials service unreachable', [...$context, 'error' => $e->getMessage()]);
            $this->unavailable();
        }

        return [$response->status(), $response->json()];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $context
     * @return array{0: int, 1: mixed}
     */
    private function viaProcess(string $path, array $body, array $context): array
    {
        try {
            $result = Process::timeout(config('services.plantilla.timeout'))
                ->input(json_encode(['path' => $path, 'body' => $body, 'id' => $context['request']], JSON_THROW_ON_ERROR))
                ->run([config('services.plantilla.node'), config('services.plantilla.cli')]);
        } catch (ProcessTimedOutException $e) {
            // As over HTTP: a calculation past the time is «not available», never an error page.
            Log::error('Financials process timed out', [...$context, 'error' => $e->getMessage()]);
            $this->unavailable();
        }

        $answer = json_decode($result->output(), true);

        if (! $result->successful() || ! is_array($answer) || ! isset($answer['status'])) {
            Log::error('Financials process failed', [...$context, 'exit' => $result->exitCode(), 'error' => mb_substr($result->errorOutput(), 0, 500)]);
            $this->unavailable();
        }

        return [(int) $answer['status'], $answer['body'] ?? null];
    }

    /**
     * «Not available», and when to try again (the service restarts in
     * seconds): also a caller's answer to a result it cannot show.
     */
    public function unavailable(): never
    {
        throw new HttpResponseException(response()->json([
            'message' => __('The financial template is not available at the moment. Please try again later.'),
        ], 503, ['Retry-After' => (string) self::RETRY_AFTER]));
    }
}
