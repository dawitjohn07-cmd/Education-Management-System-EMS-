<?php

namespace App\Services;

use App\Mail\InitialAccountPassword;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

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

        try {
            Mail::to($recipient->email)->send(new InitialAccountPassword($temporaryPassword));
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            throw new ServiceUnavailableHttpException(
                null,
                'The initial password email could not be delivered. The account was not created. Please contact the system administrator.',
                $exception,
            );
        }
    }
}
