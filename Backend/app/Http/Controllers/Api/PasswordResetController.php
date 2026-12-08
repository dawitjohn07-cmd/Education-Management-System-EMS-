<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PasswordResetOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PasswordResetController extends Controller
{
    public function __construct(
        private readonly PasswordResetOtpService $passwordResetOtpService,
    ) {}

    public function sendCode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $this->passwordResetOtpService->requestCode(
            email: (string) $validated['email'],
            ipAddress: (string) ($request->ip() ?? 'unknown'),
        );

        return response()->json([
            'message' => 'If an account uses that email address, a password reset code has been sent.',
        ], 202);
    }

    public function reset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'otp' => ['required', 'string', 'regex:/^\d{6}$/'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ], [
            'otp.regex' => 'Enter the 6-digit verification code sent to your email.',
        ]);

        $this->passwordResetOtpService->resetPassword(
            email: (string) $validated['email'],
            otpCode: (string) $validated['otp'],
            newPassword: (string) $validated['password'],
            ipAddress: (string) ($request->ip() ?? 'unknown'),
        );

        return response()->json([
            'message' => 'Password reset successfully.',
        ]);
    }
}
