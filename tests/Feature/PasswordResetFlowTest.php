<?php

namespace Tests\Feature;

use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\ResetPassword;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Mockery;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\TestCase;

class PasswordResetFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_uses_component_state_to_send_a_reset_link(): void
    {
        $user = User::factory()->create([
            'role' => 'ROLE_CUSTOMER',
            'status' => 'ACTIVE',
        ]);

        Livewire::test(ForgotPassword::class)
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertHasNoErrors()
            ->assertSet('resetLinkSent', true);

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_reset_password_uses_component_state_and_logs_the_user_in(): void
    {
        $user = User::factory()->create([
            'role' => 'ROLE_CUSTOMER',
            'status' => 'ACTIVE',
            'password' => Hash::make('old-password'),
        ]);
        $token = Password::createToken($user);

        Livewire::test(ResetPassword::class, [
            'token' => $token,
            'email' => $user->email,
        ])
            ->set('password', 'brand-new-password')
            ->set('password_confirmation', 'brand-new-password')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertSet('resetComplete', true);

        $this->assertTrue(Hash::check('brand-new-password', $user->fresh()->password));
        $this->assertSame($user->id, auth()->id());
    }

    public function test_an_invalid_token_does_not_change_the_password(): void
    {
        $user = User::factory()->create([
            'role' => 'ROLE_CUSTOMER',
            'status' => 'ACTIVE',
            'password' => Hash::make('original-password'),
        ]);
        $originalHash = $user->password;

        Livewire::test(ResetPassword::class, [
            'token' => 'not-a-real-token',
            'email' => $user->email,
        ])
            ->set('password', 'replacement-password')
            ->set('password_confirmation', 'replacement-password')
            ->call('resetPassword');

        $this->assertSame($originalHash, $user->fresh()->password);
        $this->assertNull(auth()->id());
    }

    public function test_production_log_mailer_refuses_reset_without_creating_a_token(): void
    {
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        Notification::fake();

        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        Livewire::test(ForgotPassword::class)
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertSet('resetLinkSent', false);

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        Notification::assertNothingSent();
    }

    public function test_real_query_string_reset_link_initializes_form(): void
    {
        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        $token = Password::createToken($user);
        $url = (new ResetPasswordNotification($token))->toMail($user)->actionUrl;
        $response = $this->get($url)->assertOk()
            ->assertDontSee('Invalid or expired password reset link.');
        $this->assertTrue(str_contains($response->getContent(), $token), 'Synthetic reset token must be mounted.');

    }

    public function test_production_mixed_failover_and_array_mailers_do_not_mint_reset_tokens(): void
    {
        $this->app['env'] = 'production';
        Notification::fake();

        foreach (['failover', 'array'] as $mailer) {
            config(['mail.default' => $mailer]);
            $user = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
            $message = 'Password recovery email is temporarily unavailable. Please try again later or contact support.';
            foreach ([$user->email, $mailer.'-unknown@example.test'] as $email) {
                Livewire::test(ForgotPassword::class)
                    ->set('email', $email)
                    ->call('sendResetLink')
                    ->assertSet('resetLinkSent', false)
                    ->assertSet('errorMessage', $message);
            }
            $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        }

        Notification::assertNothingSent();
    }

    public function test_configured_smtp_accepts_synthetic_reset_and_preserves_generic_response(): void
    {
        $this->app['env'] = 'production';
        config(['mail.default' => 'smtp']);
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()
            ->andReturnUsing(fn ($message, $envelope = null) => new SentMessage($message, $envelope ?? Envelope::create($message)));
        Mail::swap(new MailManager($this->app));
        Mail::extend('smtp', fn () => $transport);

        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        $message = 'If an account exists and email delivery is available, you will receive a password reset link. Please check your inbox.';
        foreach ([$user->email, 'unknown-smtp@example.test', $user->email] as $email) {
            Livewire::test(ForgotPassword::class)
                ->set('email', $email)
                ->call('sendResetLink')
                ->assertSet('resetLinkSent', true)
                ->assertSet('feedbackMessage', $message)
                ->assertSet('errorMessage', null);
        }

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_smtp_failure_is_not_a_public_account_disclosure_or_content_log(): void
    {
        $this->app['env'] = 'production';
        config(['mail.default' => 'smtp']);
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()->andThrow(new TransportException('Synthetic secret-like exception content'));
        Mail::swap(new MailManager($this->app));
        Mail::extend('smtp', fn () => $transport);
        Log::shouldReceive('warning')->once()->with('Password recovery delivery attempt failed.');

        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        $message = 'If an account exists and email delivery is available, you will receive a password reset link. Please check your inbox.';
        foreach ([$user->email, 'unknown-failed-smtp@example.test'] as $email) {
            Livewire::test(ForgotPassword::class)
                ->set('email', $email)
                ->call('sendResetLink')
                ->assertSet('resetLinkSent', true)
                ->assertSet('feedbackMessage', $message)
                ->assertSet('errorMessage', null);
        }
    }

    public function test_ineligible_account_can_reset_password_but_does_not_receive_a_session(): void
    {
        $tenant = Tenant::create([
            'name' => 'Synthetic Locked Recovery Vendor',
            'slug' => 'synthetic-locked-recovery-vendor',
            'email' => 'locked-recovery@example.test',
            'phone' => '00000000000',
            'address' => 'Synthetic test',
            'verification_status' => 'SUSPENDED',
        ]);
        foreach ([
            ['role' => 'ROLE_CUSTOMER', 'status' => 'PENDING'],
            ['role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE', 'tenant_id' => $tenant->id],
        ] as $attributes) {
            $user = User::factory()->create($attributes);
            $token = Password::createToken($user);
            Livewire::test(ResetPassword::class, ['token' => $token, 'email' => $user->email])
                ->set('password', 'synthetic-new-password')
                ->set('password_confirmation', 'synthetic-new-password')
                ->call('resetPassword')
                ->assertSet('resetComplete', true)
                ->assertRedirect(route('login'));
            $this->assertGuest();
            $this->assertTrue(Hash::check('synthetic-new-password', $user->fresh()->password));
        }
    }

    public function test_invalid_reset_token_has_same_response_for_known_and_unknown_account(): void
    {
        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        $message = 'Invalid or expired password reset link. Please request a new one.';
        foreach ([$user->email, 'unknown-reset@example.test'] as $email) {
            Livewire::test(ResetPassword::class, ['token' => 'synthetic-invalid-token', 'email' => $email])
                ->set('password', 'synthetic-new-password')
                ->set('password_confirmation', 'synthetic-new-password')
                ->call('resetPassword')
                ->assertSet('resetComplete', false)
                ->assertSet('errorMessage', $message);
        }
        $this->assertGuest();
    }
}
