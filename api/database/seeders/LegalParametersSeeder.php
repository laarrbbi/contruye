<?php

namespace Database\Seeders;

use App\Models\LegalParameter;
use App\Models\LegalRegionRate;
use App\Models\Setting;
use App\Support\Course\CourseSource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Brings the legal parameters up to the package's parametros_legales.json,
 * which the engine reads itself: it refuses a code or a community its package
 * does not hold. Run at every deploy (deploy/deploy.sh), so a new package
 * never leaves the tables behind it.
 *
 * - A rate the package has keeps the admin's value; its texts (label, cell,
 *   legal basis, source, where it is used, the 2002 value, the order) are
 *   the package's.
 * - A rate the package adds, or brings back, comes with the package's value,
 *   and the review date becomes the package's until the admin reviews them.
 * - A rate the package no longer has is retired, never deleted: no longer
 *   sent, shown or edited.
 *
 * All or nothing: a package it cannot use (a rate that is not a fraction, a
 * code twice, a field missing) writes nothing, and says why.
 */
class LegalParametersSeeder extends Seeder
{
    public const PACKAGE_FILE = '2_plantilla_financiera/plantilla/parametros_legales.json';

    /** @var array{added: list<string>, retired: list<string>} */
    private array $report = ['added' => [], 'retired' => []];

    public function run(): void
    {
        $package = CourseSource::fromConfig()->json(self::PACKAGE_FILE);
        $this->check($package);
        $this->report = ['added' => [], 'retired' => []];

        DB::transaction(function () use ($package) {
            $parameters = LegalParameter::withTrashed()->lockForUpdate()->get()->keyBy('code');
            foreach ($package['parametros'] as $i => $p) {
                $row = $this->place($parameters->pull($p['codigo']) ?? (new LegalParameter)->forceFill(['code' => $p['codigo']]), $p['codigo'], ['value' => $p['valor']]);
                $row->forceFill([
                    'label' => $p['etiqueta'],
                    'cell' => $p['celda'],
                    'original_value' => $p['valor_original_2002'] ?? null,
                    'legal_basis' => $p['base_legal'],
                    'source' => $p['fuente'] ?? null,
                    'used_in' => $p['donde_se_usa'],
                    'order' => $i + 1,
                ])->save();
            }
            $this->retire($parameters, 'code');

            $regions = LegalRegionRate::withTrashed()->lockForUpdate()->get()->keyBy('name');
            foreach ($package['comunidades'] as $i => $c) {
                $row = $this->place($regions->pull($c['nombre']) ?? (new LegalRegionRate)->forceFill(['name' => $c['nombre']]), $c['nombre'], ['itp' => $c['itp'], 'ajd' => $c['ajd']]);
                $row->forceFill([
                    'note' => ($c['nota'] ?? '') === '' ? null : $c['nota'],
                    'order' => $i + 1,
                ])->save();
            }
            $this->retire($regions, 'name');

            // Values the admin has not reviewed are in force: the package's review stands for them.
            if ($this->report['added'] !== []) {
                Setting::setValue('legal.review', ['at' => $package['revisado'], 'by' => null]);
            }
        });

        $list = fn (array $keys) => $keys === [] ? 'none' : implode(', ', $keys);
        $this->command?->info("Legal parameters up to the package. Added: {$list($this->report['added'])}. Retired: {$list($this->report['retired'])}.");
        if ($this->report['added'] !== []) {
            $this->command?->warn('Review them in /admin/templates: until then the review date is the package\'s.');
        }
    }

    /**
     * A new rate, or one coming back, takes the package's values; one in
     * force keeps the admin's.
     *
     * @param  array<string, mixed>  $values
     */
    private function place(LegalParameter|LegalRegionRate $row, string $key, array $values): LegalParameter|LegalRegionRate
    {
        if ($row->exists && ! $row->trashed()) {
            return $row;
        }

        $this->report['added'][] = $key;

        return $row->forceFill([...$values, $row->getDeletedAtColumn() => null]);
    }

    /** @param  Collection<string, LegalParameter|LegalRegionRate>  $left  the rates the package no longer has */
    private function retire(Collection $left, string $key): void
    {
        foreach ($left as $row) {
            if (! $row->trashed()) {
                $row->delete();
                $this->report['retired'][] = $row->{$key};
            }
        }
    }

    private function check(mixed $package): void
    {
        $fraction = ['required', 'numeric', 'min:0', 'lt:1'];
        $validator = Validator::make(is_array($package) ? $package : [], [
            'revisado' => ['required', 'date_format:Y-m-d'],
            'parametros' => ['required', 'list'],
            'parametros.*' => ['array'],
            'parametros.*.codigo' => ['required', 'string', 'max:40', 'distinct'],
            'parametros.*.etiqueta' => ['required', 'string', 'max:255'],
            'parametros.*.celda' => ['required', 'string', 'max:10'],
            'parametros.*.valor' => $fraction,
            'parametros.*.valor_original_2002' => ['nullable', 'numeric', 'min:0', 'lt:1'],
            'parametros.*.base_legal' => ['required', 'string', 'max:255'],
            'parametros.*.fuente' => ['nullable', 'string', 'max:255'],
            'parametros.*.donde_se_usa' => ['required', 'string'],
            'comunidades' => ['required', 'list'],
            'comunidades.*' => ['array'],
            'comunidades.*.nombre' => ['required', 'string', 'max:80', 'distinct'],
            'comunidades.*.itp' => $fraction,
            'comunidades.*.ajd' => $fraction,
            'comunidades.*.nota' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            throw new RuntimeException(self::PACKAGE_FILE.' cannot be used, nothing was written: '.implode(' ', $validator->errors()->all()));
        }
    }
}
