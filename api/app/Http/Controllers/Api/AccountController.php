<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Account\DeviceSessions;
use App\Support\Account\PersonalDataExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

/**
 * The account page's own actions: the e-mail and the password (each behind
 * the current password), the devices the account is open on, and a copy of
 * everything the platform holds about the student.
 */
class AccountController extends Controller
{
    public function updateEmail(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        // Checked free, and stored, as every e-mail is (User::normalizeEmail).
        if (is_string($request->input('email'))) {
            $request->merge(['email' => User::normalizeEmail($request->input('email'))]);
        }

        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required', 'string', 'current_password:web'],
        ]);

        $user->forceFill(['email' => $data['email']])->save();

        return UserResource::make($user->load('province'));
    }

    /**
     * A new password closes every other device: whoever had the old one (a
     * lost phone, a shared computer) is signed out with it.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ]);

        $user->forceFill(['password' => Hash::make($data['password'])])->save();

        $session = $request->hasSession() ? $request->session() : null;
        $closed = DeviceSessions::closeOthers($user, $session?->getId());

        // A fresh id for this device too: the old one was issued under the old
        // password.
        $session?->migrate(true);

        return response()->json(['data' => ['closed_sessions' => $closed]]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $current = $request->hasSession() ? $request->session()->getId() : null;

        return response()->json([
            'data' => DeviceSessions::list($request->user(), $current),
            'meta' => ['supported' => DeviceSessions::supported(), 'max_devices' => config('auth.max_devices')],
        ]);
    }

    public function closeSession(Request $request, string $session): Response
    {
        $current = $request->hasSession() ? $request->session()->getId() : null;

        abort_unless(DeviceSessions::close($request->user(), $session, $current), 404);

        return response()->noContent();
    }

    public function closeOtherSessions(Request $request): JsonResponse
    {
        $current = $request->hasSession() ? $request->session()->getId() : null;

        return response()->json(['data' => ['closed_sessions' => DeviceSessions::closeOthers($request->user(), $current)]]);
    }

    /**
     * Everything the platform holds about the student, as one JSON file: the
     * right of access and portability (RGPD arts. 15 and 20). What goes in,
     * and what stays out and why: PersonalDataExport.
     */
    public function export(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $name = 'construye-mis-datos-'.now()->format('Y-m-d').'.json';

        return response()->json(PersonalDataExport::for($user), 200, [
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
