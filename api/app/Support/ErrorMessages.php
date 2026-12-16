<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

/**
 * What an API caller reads when Laravel, not the app, words the error.
 *
 * Laravel answers those in English: «CSRF token mismatch.», «The route
 * api/x could not be found.», «Server Error». The SPA shows `message` as it
 * comes, so a student read them on a Spanish or an Arabic page. They become
 * a generic message for their status, in the reader's language.
 *
 * The app's own messages are translated where they are written, and they
 * pass untouched.
 */
final class ErrorMessages
{
    /** Laravel's and Symfony's own wording of an HTTP error. */
    private const FRAMEWORK = [
        '',                             // a bare abort(404)
        'Not found.',                   // a record that is not there
        'This action is unauthorized.', // a form request's authorize() refused
        'Invalid signature.',           // a signed link that was altered or expired
        'CSRF token mismatch.',         // the form's token is from a session that ended (419)
        'Service Unavailable',          // maintenance mode, during a deploy
        'Bad request.',                 // a request that cannot be read
        'The POST data is too large.',  // a file over the server's limit
    ];

    /** The message for an HTTP error, or null when the app wrote its own. */
    public static function forHttpException(HttpExceptionInterface $e): ?string
    {
        return self::isFrameworks($e) ? self::generic($e->getStatusCode()) : null;
    }

    /**
     * An error the code did not expect: Laravel answers a JSON caller 500
     * {"message": "Server Error"} outside debug mode. Only that body is
     * replaced, with the same status and headers; in debug mode the real
     * message stays, and the app's own 5xx messages pass untouched.
     */
    public static function forUnexpected(Response $response): Response
    {
        if (! $response instanceof JsonResponse || $response->getData(true) !== ['message' => 'Server Error']) {
            return $response;
        }

        return $response->setData(['message' => self::generic($response->getStatusCode())]);
    }

    private static function isFrameworks(HttpExceptionInterface $e): bool
    {
        $message = $e->getMessage();

        return in_array($message, self::FRAMEWORK, true)
            // A route model that is not there named the model and its id.
            || str_starts_with($message, 'No query results for model')
            // The router: an address no route answers…
            || preg_match('/^The route .* could not be found\.$/s', $message) === 1
            // …or a method the route does not take.
            || $e instanceof MethodNotAllowedHttpException;
    }

    private static function generic(int $status): ?string
    {
        return match (true) {
            $status === 400 => __('This request could not be read.'),
            $status === 401 => __('Unauthenticated.'),
            $status === 403 => __('You do not have access to this.'),
            $status === 404 => __('Not found.'),
            $status === 405 => __('This action is not available here.'),
            $status === 413 => __('The file you sent is too large.'),
            $status === 419 => __('Your session has expired. Reload the page and try again.'),
            $status === 503 => __('The platform is not available right now. Please try again in a few minutes.'),
            $status >= 500 => __('Something went wrong on our side. Please try again in a moment.'),
            default => null,
        };
    }
}
