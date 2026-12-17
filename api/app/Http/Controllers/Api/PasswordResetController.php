<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    /**
     * Send a password reset link to the given email address.
     *
     * Always answers 202, with nothing, whether or not an account exists:
     * no user enumeration.
     */
    public function sendLink(ForgotPasswordRequest $request): Response
    {
        Password::sendResetLink($request->only('email'));

        // Accepted, and the same answer for an address with no account: the
        // link, when there is one to send, goes from the queue.
        return response()->noContent(202);
    }

    /**
     * Reset the user's password using a token from the reset email.
     */
    public function reset(ResetPasswordRequest $request): Response
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password, // hashed via the model's 'hashed' cast
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__('This password reset link is invalid or has expired.')],
            ]);
        }

        return response()->noContent();
    }
}
