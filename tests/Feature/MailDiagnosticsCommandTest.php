<?php

namespace Tests\Feature;

use App\Mail\MailDiagnostic;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailDiagnosticsCommandTest extends TestCase
{
    public function test_it_prints_configuration_and_sends_a_test_message(): void
    {
        Mail::fake();
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.test',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.transport' => 'smtp',
        ]);

        $this->artisan('mail:diagnose', ['--send' => 'ops@example.test'])
            ->expectsOutputToContain('smtp.example.test')
            ->expectsOutputToContain('587')
            ->expectsOutputToContain('Test message accepted')
            ->assertSuccessful();

        Mail::assertSent(MailDiagnostic::class, fn (MailDiagnostic $mail) => $mail->hasTo('ops@example.test'));
    }

    public function test_it_warns_when_the_log_mailer_is_active(): void
    {
        Mail::fake();
        config(['mail.default' => 'log']);

        $this->artisan('mail:diagnose')
            ->expectsOutputToContain('MAIL_MAILER=log')
            ->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_it_rejects_an_invalid_recipient(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);

        $this->artisan('mail:diagnose', ['--send' => 'not-an-email'])
            ->expectsOutputToContain('Invalid recipient address')
            ->assertFailed();

        Mail::assertNothingSent();
    }
}
