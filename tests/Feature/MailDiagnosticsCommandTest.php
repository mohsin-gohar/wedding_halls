<?php

namespace Tests\Feature;

use App\Mail\MailDiagnostic;
use Illuminate\Mail\PendingMail;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailDiagnosticsCommandTest extends TestCase
{
    public function test_blank_smtp_url_does_not_override_explicit_smtp_transport(): void
    {
        $original = $_ENV;
        $originalServer = $_SERVER;
        try {
            $_ENV['MAIL_URL'] = $_SERVER['MAIL_URL'] = ' ';
            $mail = require config_path('mail.php');

            $this->assertNull($mail['mailers']['smtp']['url']);
            $this->assertSame('smtp', $mail['mailers']['smtp']['transport']);

            $_ENV['MAIL_URL'] = $_SERVER['MAIL_URL'] = 'smtp://smtp.example.test:587';
            $mail = require config_path('mail.php');
            $this->assertSame('smtp://smtp.example.test:587', $mail['mailers']['smtp']['url']);
        } finally {
            $_ENV = $original;
            $_SERVER = $originalServer;
        }
    }

    public function test_it_prints_configuration_and_sends_a_test_message(): void
    {
        $pending = \Mockery::mock(PendingMail::class);
        $pending->shouldReceive('send')->once()->with(\Mockery::type(MailDiagnostic::class))
            ->andReturn(\Mockery::mock(SentMessage::class));
        Mail::shouldReceive('to')->once()->with('ops@example.test')->andReturn($pending);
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

    public function test_live_verification_refuses_non_delivering_and_mixed_paths(): void
    {
        Mail::fake();

        foreach (['array', 'log', 'failover'] as $mailer) {
            config(['mail.default' => $mailer]);
            $this->artisan('mail:diagnose', ['--send' => 'ops@example.test'])
                ->expectsOutputToContain('No live test sent')
                ->assertFailed();
        }

        config(['mail.default' => 'smtp', 'mail.mailers.smtp.url' => 'log://localhost']);
        $this->artisan('mail:diagnose', ['--send' => 'ops@example.test'])
            ->expectsOutputToContain('No live test sent')
            ->assertFailed();

        Mail::assertNothingSent();
    }

    public function test_no_transport_acceptance_is_not_success(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);

        $this->artisan('mail:diagnose', ['--send' => 'ops@example.test'])
            ->expectsOutputToContain('did not return an acceptance receipt')
            ->assertFailed();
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
