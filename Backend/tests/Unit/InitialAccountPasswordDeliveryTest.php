<?php

namespace Tests\Unit;

use App\Mail\InitialAccountPassword;
use App\Models\User;
use App\Services\InitialAccountPasswordDelivery;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Mockery;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class InitialAccountPasswordDeliveryTest extends TestCase
{
    public function test_smtp_delivery_failure_returns_a_safe_service_error(): void
    {
        $recipient = new User(['name' => 'Taylor Teacher', 'email' => 'teacher@example.test']);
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

        app(InitialAccountPasswordDelivery::class)->send($recipient, 'teacher', 'temporary-password');
    }

    public function test_delivery_sends_a_formal_role_specific_welcome_email_with_credentials(): void
    {
        Mail::fake();
        $recipient = new User(['name' => 'Taylor Teacher', 'email' => 'taylor@example.test']);

        app(InitialAccountPasswordDelivery::class)->send($recipient, 'teacher', 'temporary-password');

        Mail::assertSent(InitialAccountPassword::class, function (InitialAccountPassword $mail): bool {
            $emailContent = $mail->content();
            $viewData = $emailContent->with;

            return $mail->hasTo('taylor@example.test')
                && $mail->fullName === 'Taylor Teacher'
                && $mail->emailAddress === 'taylor@example.test'
                && $mail->roleName === 'Teacher'
                && $mail->temporaryPassword === 'temporary-password'
                && $mail->envelope()->subject === 'Welcome to EMS – Your Account Credentials'
                && $emailContent->view === 'emails.initial-account-password'
                && $viewData['fullName'] === 'Taylor Teacher'
                && $viewData['emailAddress'] === 'taylor@example.test'
                && $viewData['roleName'] === 'Teacher'
                && $viewData['temporaryPassword'] === 'temporary-password';
        });

        $template = file_get_contents(resource_path('views/emails/initial-account-password.blade.php'));
        $this->assertIsString($template);
        $this->assertStringContainsString('Dear {{ $fullName }}', $template);
        $this->assertStringContainsString('{{ $roleName }} account', $template);
        $this->assertStringContainsString('Login Email:', $template);
        $this->assertStringContainsString('{{ $emailAddress }}', $template);
        $this->assertStringContainsString('Initial Password:', $template);
        $this->assertStringContainsString('{{ $temporaryPassword }}', $template);
        $this->assertStringContainsString('change your password', $template);
        $this->assertStringContainsString('EMS Administration Team', $template);
    }

    public function test_system_admin_credentials_are_not_sent_by_the_automated_email_helper(): void
    {
        Mail::fake();
        $admin = new User(['name' => 'EMS System Administrator', 'email' => 'admin@example.test']);

        try {
            app(InitialAccountPasswordDelivery::class)->send($admin, 'system_admin', 'temporary-password');
            $this->fail('System Admin credential email delivery must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('role', $exception->errors());
        }

        Mail::assertNothingSent();
    }
}
