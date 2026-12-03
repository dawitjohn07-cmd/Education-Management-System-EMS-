<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InitialAccountPassword extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $fullName,
        public readonly string $emailAddress,
        public readonly string $roleName,
        public readonly string $temporaryPassword,
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Welcome to EMS – Your Account Credentials',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.initial-account-password',
            with: [
                'fullName' => $this->fullName,
                'emailAddress' => $this->emailAddress,
                'roleName' => $this->roleName,
                'temporaryPassword' => $this->temporaryPassword,
            ],
        );
    }
}
