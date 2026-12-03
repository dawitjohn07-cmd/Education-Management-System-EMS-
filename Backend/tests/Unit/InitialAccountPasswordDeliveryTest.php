<?php

namespace Tests\Unit;

use App\Mail\InitialAccountPassword;
use App\Models\User;
use App\Services\InitialAccountPasswordDelivery;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class InitialAccountPasswordDeliveryTest extends TestCase
{
    public function test_smtp_delivery_failure_returns_a_safe_service_error(): void
    {
        $recipient = new User(['email' => 'teacher@example.test']);
        $pendingMail = Mockery::mock(PendingMail::class);
        $pendingMail->shouldReceive('send')
            ->once()
            ->with(Mockery::type(InitialAccountPassword::class))
            ->andThrow(new TransportException('SMTP credentials rejected'));
        Mail::shouldReceive('to')
            ->once()
            ->with('teacher@example.test')
            ->andReturn($pendingMail);

        $this->expectException(ServiceUnavailableHttpException::class);
        $this->expectExceptionMessage('The initial password email could not be delivered. The account was not created. Please contact the system administrator.');

        app(InitialAccountPasswordDelivery::class)->send($recipient, 'temporary-password');
    }
}
