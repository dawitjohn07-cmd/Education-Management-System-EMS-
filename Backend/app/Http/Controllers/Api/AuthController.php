<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);
        $remember = (bool) $request->validated('remember', false);

        if (! Auth::guard('web')->attempt($credentials, $remember)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        $user = $request->user('web');

        if (! $user instanceof User || ! $user->is_active) {
            Auth::guard('web')->logout();

            throw ValidationException::withMessages([
                'email' => ['This account is inactive.'],
            ]);
        }

        $request->session()->regenerate();

        return response()->json(['data' => $this->userPayload($user)]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()->json(['data' => $this->userPayload($user)]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required', 'current_password:sanctum'],
        ]);

        $emailChanged = $user->email !== $validated['email'];
        $user->fill(collect($validated)->only(['name', 'email'])->all());
        if ($emailChanged) {
            $user->email_verified_at = null;
        }
        $user->save();
        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json(['data' => $this->userPayload($user)]);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email address is already verified.']);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'A verification link has been sent to your email address.'], 202);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $validated = $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'string', 'min:12', 'confirmed', 'different:current_password'],
        ]);

        $user->forceFill([
            'password' => $validated['password'],
            'temporary_password' => null,
            'remember_token' => Str::random(60),
            'must_change_password' => false,
        ])->save();

        return response()->json(['message' => 'Password changed successfully.']);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    /** @return array{id: int, name: string, email: string, email_verified: bool, must_change_password: bool, roles: list<string>, schools: list<array{id: int, name: string}>, education_officer_scope: array{access_level: string, region_id: int|null, region_name: string|null, school_id: int|null, school_name: string|null}|null} */
    private function userPayload(User $user): array
    {
        $schools = $user->schools()
            ->wherePivot('status', 'active')
            ->orderBy('schools.name')
            ->get(['schools.id', 'schools.name']);

        if ($user->hasRole('record_officer') && $schools->count() !== 1) {
            abort(403, 'Your account must have exactly one active school assignment. Contact the System Admin.');
        }

        $officer = $user->hasRole('education_officer')
            ? $user->educationOfficerProfile()->with(['region:id,name', 'school:id,name,region_id'])->first()
            : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->hasVerifiedEmail(),
            'must_change_password' => (bool) $user->must_change_password,
            'roles' => $user->roles()->orderBy('name')->pluck('name')->all(),
            'schools' => $schools
                ->map(fn (School $school): array => ['id' => (int) $school->id, 'name' => $school->name])
                ->all(),
            'education_officer_scope' => $officer === null ? null : [
                'access_level' => (string) $officer->access_level,
                'region_id' => $officer->region_id === null ? null : (int) $officer->region_id,
                'region_name' => $officer->region?->name,
                'school_id' => $officer->school_id === null ? null : (int) $officer->school_id,
                'school_name' => $officer->school?->name,
            ],
        ];
    }
}
