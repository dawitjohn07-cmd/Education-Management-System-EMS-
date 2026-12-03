<?php

namespace App\Services;

use App\Mail\InitialAccountPassword;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class InitialAccountPasswordDelivery
{
    public function send(User $recipient, string $role, string $temporaryPassword): void
    {
        $roleName = match ($role) {
            'student' => 'Student',
            'parent' => 'Parent',
            'teacher' => 'Teacher',
            'record_officer' => 'Record Officer',
            'director' => 'Director',
            'education_officer' => 'Education Officer',
            'system_admin' => throw ValidationException::withMessages([
                'role' => ['System Admin accounts are created through the interactive bootstrap process and do not use credential email delivery.'],
            ]),
            default => throw new InvalidArgumentException('A supported account role is required for credential email delivery.'),
        };

        $defaultMailer = (string) config('mail.default');
        $mailerConfiguration = config('mail.mailers.'.$defaultMailer, []);
        $hasLogFallback = ($mailerConfiguration['transport'] ?? null) === 'failover'
            && in_array('log', $mailerConfiguration['mailers'] ?? [], true);

        if (
            ! app()->environment('testing')
            && (in_array($defaultMailer, ['array', 'log'], true) || $hasLogFallback)
        ) {
            throw new ServiceUnavailableHttpException(
                null,
                'Email delivery is not configured. The account was not created.',
            );
        }

        try {
            Mail::to($recipient->email)->send(new InitialAccountPassword(
                $recipient->name,
                $recipient->email,
                $roleName,
                $temporaryPassword,
            ));
            Log::info('Initial account credential email delivered.', [
                'user_id' => $recipient->id,
                'role' => $role,
            ]);
        } catch (TransportExceptionInterface $exception) {
            Log::error('Initial account credential email delivery failed.', [
                'user_id' => $recipient->id,
                'role' => $role,
                'exception' => $exception::class,
            ]);
            report($exception);

            throw new ServiceUnavailableHttpException(
                null,
                'The initial password email could not be delivered. The account was not created. Please contact the system administrator.',
                $exception,
            );
        }
    }
}
