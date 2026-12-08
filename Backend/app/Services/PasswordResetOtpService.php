<?php

namespace App\Services;

use App\Mail\PasswordResetOtpMail;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class PasswordResetOtpService
{
    public const OTP_LENGTH = 6;

    public const OTP_TTL_MINUTES = 10;

    public const MAX_REQUEST_ATTEMPTS_PER_EMAIL = 3;

    public const REQUEST_DECAY_SECONDS = 600;

    public const MAX_REQUEST_ATTEMPTS_PER_IP = 10;

    public const MAX_VERIFY_ATTEMPTS_PER_EMAIL = 5;

    public const VERIFY_DECAY_SECONDS = 900;

    public const MAX_FAILED_ATTEMPTS_PER_CODE = 5;

    public function requestCode(string $email, string $ipAddress): void
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $emailLimitKey = $this->requestEmailRateLimitKey($normalizedEmail);
        $ipLimitKey = $this->requestIpRateLimitKey($ipAddress);

        $this->assertWithinRateLimit(
            $emailLimitKey,
            self::MAX_REQUEST_ATTEMPTS_PER_EMAIL,
            'Too many password reset code requests. Please wait before requesting another code.',
        );
        $this->assertWithinRateLimit(
            $ipLimitKey,
            self::MAX_REQUEST_ATTEMPTS_PER_IP,
            'Too many password reset code requests. Please wait before requesting another code.',
        );

        RateLimiter::hit($emailLimitKey, self::REQUEST_DECAY_SECONDS);
        RateLimiter::hit($ipLimitKey, self::REQUEST_DECAY_SECONDS);

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->where('is_active', true)
            ->first();

        if (! $user instanceof User) {
            return;
        }

        $otpCode = str_pad((string) random_int(0, (10 ** self::OTP_LENGTH) - 1), self::OTP_LENGTH, '0', STR_PAD_LEFT);
        $hashedOtp = Hash::make($otpCode);

        DB::transaction(function () use ($normalizedEmail, $hashedOtp): void {
            DB::table('password_reset_tokens')
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->delete();

            DB::table('password_reset_tokens')->insert([
                'email' => $normalizedEmail,
                'token' => $hashedOtp,
                'created_at' => now(),
            ]);
        });

        Cache::forget($this->codeFailureCacheKey($normalizedEmail));

        Mail::to($user->email)->send(new PasswordResetOtpMail(
            fullName: $user->name,
            otpCode: $otpCode,
            expiresInMinutes: self::OTP_TTL_MINUTES,
        ));
    }

    public function resetPassword(string $email, string $otpCode, string $newPassword, string $ipAddress): void
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $candidateCode = trim($otpCode);

        $verifyEmailLimitKey = $this->verifyEmailRateLimitKey($normalizedEmail);
        $verifyIpLimitKey = $this->verifyIpRateLimitKey($normalizedEmail, $ipAddress);

        $this->assertWithinRateLimit(
            $verifyEmailLimitKey,
            self::MAX_VERIFY_ATTEMPTS_PER_EMAIL,
            'Too many verification attempts. Please wait and request a new reset code.',
        );
        $this->assertWithinRateLimit(
            $verifyIpLimitKey,
            self::MAX_VERIFY_ATTEMPTS_PER_EMAIL,
            'Too many verification attempts. Please wait and request a new reset code.',
        );

        /** @var array{status: 'reset'|'invalid', user: User|null} $outcome */
        $outcome = DB::transaction(function () use ($normalizedEmail, $candidateCode, $newPassword): array {
            $tokenRow = DB::table('password_reset_tokens')
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->lockForUpdate()
                ->first();

            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($tokenRow === null || ! $user instanceof User) {
                if ($tokenRow !== null && ! $user instanceof User) {
                    DB::table('password_reset_tokens')
                        ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                        ->delete();
                }

                return ['status' => 'invalid', 'user' => null];
            }

            $createdAt = $tokenRow->created_at !== null ? Carbon::parse((string) $tokenRow->created_at) : null;
            if ($createdAt === null || $createdAt->copy()->addMinutes(self::OTP_TTL_MINUTES)->isPast()) {
                DB::table('password_reset_tokens')
                    ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                    ->delete();
                Cache::forget($this->codeFailureCacheKey($normalizedEmail));

                return ['status' => 'invalid', 'user' => null];
            }

            if (! Hash::check($candidateCode, (string) $tokenRow->token)) {
                $failureKey = $this->codeFailureCacheKey($normalizedEmail);
                $failures = (int) Cache::get($failureKey, 0) + 1;
                Cache::put($failureKey, $failures, now()->addMinutes(self::OTP_TTL_MINUTES));

                if ($failures >= self::MAX_FAILED_ATTEMPTS_PER_CODE) {
                    DB::table('password_reset_tokens')
                        ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                        ->delete();
                    Cache::forget($failureKey);
                }

                return ['status' => 'invalid', 'user' => null];
            }

            DB::table('password_reset_tokens')
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->delete();
            Cache::forget($this->codeFailureCacheKey($normalizedEmail));

            $user->forceFill([
                'password' => $newPassword,
                'temporary_password' => null,
                'remember_token' => Str::random(60),
                'must_change_password' => false,
            ])->save();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            return ['status' => 'reset', 'user' => $user];
        });

        if ($outcome['status'] !== 'reset' || ! $outcome['user'] instanceof User) {
            RateLimiter::hit($verifyEmailLimitKey, self::VERIFY_DECAY_SECONDS);
            RateLimiter::hit($verifyIpLimitKey, self::VERIFY_DECAY_SECONDS);

            throw ValidationException::withMessages([
                'otp' => ['The verification code is invalid or has expired. Request a new code and try again.'],
            ]);
        }

        RateLimiter::clear($verifyEmailLimitKey);
        RateLimiter::clear($verifyIpLimitKey);

        event(new PasswordReset($outcome['user']));
    }

    private function assertWithinRateLimit(string $key, int $maxAttempts, string $message): void
    {
        if (! RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return;
        }

        $retryAfter = max(1, RateLimiter::availableIn($key));

        throw new TooManyRequestsHttpException($retryAfter, $message);
    }

    private function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private function requestEmailRateLimitKey(string $normalizedEmail): string
    {
        return 'password-reset-otp:request:email:'.sha1($normalizedEmail);
    }

    private function requestIpRateLimitKey(string $ipAddress): string
    {
        return 'password-reset-otp:request:ip:'.sha1($ipAddress);
    }

    private function verifyEmailRateLimitKey(string $normalizedEmail): string
    {
        return 'password-reset-otp:verify:email:'.sha1($normalizedEmail);
    }

    private function verifyIpRateLimitKey(string $normalizedEmail, string $ipAddress): string
    {
        return 'password-reset-otp:verify:pair:'.sha1($normalizedEmail.'|'.$ipAddress);
    }

    private function codeFailureCacheKey(string $normalizedEmail): string
    {
        return 'password-reset-otp:code-failures:'.sha1($normalizedEmail);
    }
}
