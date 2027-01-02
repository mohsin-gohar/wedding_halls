<?php

namespace Tests\Feature;

use App\Livewire\Auth\VerifyEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Mockery;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\TestCase;

class EmailVerificationSignedLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_query_link_verifies_the_account_on_initial_get(): void
    {
        $user = User::factory()->create([
            'email' => 'verify-query@example.test',
            'email_verified_at' => null,
        ]);
        $token = hash_hmac('sha256', $user->email.'|'.$user->id, config('app.key'));
        $url = URL::temporarySignedRoute(
            'verify.email',
            now()->addHour(),
            ['token' => $token, 'email' => $user->email]
        );

        $this->get($url)
            ->assertOk()
            ->assertSee('Email Verified');

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_expired_signed_link_does_not_verify_the_account(): void
    {
        $user = User::factory()->create([
            'email' => 'verify-expired@example.test',
            'email_verified_at' => null,
        ]);
        $token = hash_hmac('sha256', $user->email.'|'.$user->id, config('app.key'));
        $url = URL::temporarySignedRoute(
            'verify.email',
            now()->subMinute(),
            ['token' => $token, 'email' => $user->email]
        );

        $this->get($url)
            ->assertOk()
            ->assertSee('Invalid or expired verification link');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verification_resend_skips_log_and_mixed_fallback_before_composition(): void
    {
        $user = User::factory()->create([
            'email' => 'verification-disabled@example.test',
            'email_verified_at' => null,
        ]);
        $composed = 0;
        View::composer('emails.verify-email', function () use (&$composed): void {
            $composed++;
        });
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('__toString')->andReturn('smtp://test-only');
        $transport->shouldReceive('send')->never();
        Mail::swap(new MailManager($this->app));
        Mail::extend('smtp', fn () => $transport);

        foreach (['log', 'failover'] as $mailer) {
            config(['mail.default' => $mailer]);

            foreach ([$user->email, 'unknown@example.test'] as $email) {
                Livewire::test(VerifyEmail::class)
                    ->set('email', $email)
                    ->call('resendVerification')
                    ->assertHasNoErrors()
                    ->assertSet('feedbackMessage', null)
                    ->assertSee('Verification email is temporarily unavailable.');
            }
        }

        $this->assertSame(0, $composed);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verification_email_renders_the_signed_link_without_missing_view_components(): void
    {
        $user = User::factory()->create(['name' => 'Synthetic Recipient', 'email_verified_at' => null]);
        $token = hash_hmac('sha256', $user->email.'|'.$user->id, config('app.key'));
        $url = URL::temporarySignedRoute(
            'verify.email',
            now()->addHour(),
            ['token' => $token, 'email' => $user->email]
        );

        $html = view('emails.verify-email', [
            'user' => $user,
            'token' => $token,
            'verificationUrl' => $url,
        ])->render();

        $this->assertStringContainsString('Hello Synthetic Recipient', $html);
        $this->assertStringContainsString('href="'.e($url).'"', $html);
        $this->assertStringContainsString('Verify Email Address', $html);
    }

    public function test_direct_verification_resend_uses_delivery_transport(): void
    {
        config(['mail.default' => 'smtp']);
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()
            ->andReturnUsing(fn ($message, $envelope = null) => new SentMessage($message, $envelope ?? Envelope::create($message)));
        Mail::swap(new MailManager($this->app));
        Mail::extend('smtp', fn () => $transport);

        $user = User::factory()->create(['email_verified_at' => null]);

        Livewire::test(VerifyEmail::class)
            ->set('email', $user->email)
            ->call('resendVerification')
            ->assertHasNoErrors()
            ->assertSet('errorMessage', null)
            ->assertSee('If this address is registered and still needs verification');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verification_delivery_failure_has_generic_feedback_and_safe_log(): void
    {
        config(['mail.default' => 'smtp']);
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()->andThrow(new TransportException('Synthetic confidential SMTP diagnostics'));
        Mail::swap(new MailManager($this->app));
        Mail::extend('smtp', fn () => $transport);
        Log::spy();

        $user = User::factory()->create(['email_verified_at' => null]);
        $feedback = 'If this address is registered and still needs verification, and email delivery is available, a verification email will be sent.';

        foreach ([$user->email, 'unknown@example.test'] as $email) {
            Livewire::test(VerifyEmail::class)
                ->set('email', $email)
                ->call('resendVerification')
                ->assertHasNoErrors()
                ->assertSet('errorMessage', null)
                ->assertSet('feedbackMessage', $feedback);
        }

        Log::shouldHaveReceived('warning')->once()->with('Verification email delivery attempt failed.');
        $this->assertNull($user->fresh()->email_verified_at);
    }
}
