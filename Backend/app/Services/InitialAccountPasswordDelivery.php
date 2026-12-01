<?php

namespace App\Services;

use App\Mail\InitialAccountPassword;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class InitialAccountPasswordDelivery
{
    public function send(User $recipient, string $temporaryPassword): void
    {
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

        Mail::to($recipient->email)->send(new InitialAccountPassword($temporaryPassword));
    }
}
