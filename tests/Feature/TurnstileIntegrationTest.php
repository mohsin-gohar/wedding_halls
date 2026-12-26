<?php

namespace Tests\Feature;

use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\CustomerLogin;
use App\Livewire\CustomerRegister;
use App\Livewire\PublicContact;
use App\Models\User;
use App\Support\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TurnstileIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'qa.example.test';

    private const VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => 'synthetic-public-key',
            'services.turnstile.secret_key' => 'synthetic-private-key',
            'services.turnstile.hostname' => self::HOST,
        ]);
        Http::preventStrayRequests();
    }

    public function test_verifier_checks_action_hostname_and_one_time_redemption(): void
    {
        Http::fake([self::VERIFY => Http::sequence()
            ->push(['success' => true, 'hostname' => self::HOST, 'action' => 'login'])
            ->push(['success' => true, 'hostname' => 'other.example.test', 'action' => 'login'])
            ->push(['success' => true, 'hostname' => self::HOST, 'action' => 'contact'])
            ->push(['success' => false, 'error-codes' => ['timeout-or-duplicate']])
            ->push([], 503)]);
        $this->assertFalse(Turnstile::verify(null, 'login'));
        $this->assertFalse(Turnstile::verify(str_repeat('a', 2049), 'login'));
        $this->assertTrue(Turnstile::verify('first', 'login'));
        $this->assertFalse(Turnstile::verify('first', 'login'));
        foreach (['second', 'third', 'fourth', 'fifth'] as $token) {
            $this->assertFalse(Turnstile::verify($token, 'login'));
        }
        Http::assertSentCount(5);
        Http::assertSent(fn ($request) => $request->url() === self::VERIFY
            && $request['secret'] === 'synthetic-private-key' && $request['response'] === 'first'
            && ! isset($request['remoteip']));
    }

    public function test_missing_config_fails_closed_disabled_mode_skips_provider(): void
    {
        Http::fake();
        config(['services.turnstile.secret_key' => null]);
        $this->assertFalse(Turnstile::verify('token', 'login'));
        config(['services.turnstile.enabled' => false]);
        $this->assertTrue(Turnstile::verify(null, 'login'));
        Http::assertNothingSent();
        $this->get('/login')->assertOk()->assertDontSee('data-turnstile-widget', false)
            ->assertDontSee('js/turnstile.js', false);
    }

    public function test_enabled_widget_has_correct_csp_and_only_public_key(): void
    {
        $response = $this->get('/login')->assertOk()->assertSee('data-turnstile-widget', false)
            ->assertSee('synthetic-public-key')->assertDontSee('synthetic-private-key');
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression('/script-src[^;]+https:\/\/challenges\.cloudflare\.com/', $csp);
        $this->assertMatchesRegularExpression('/frame-src[^;]+https:\/\/challenges\.cloudflare\.com/', $csp);
    }

    public static function logins(): array
    {
        return [
            ['/login', 'login'], ['/customer/login', 'customer_login'],
            [Login::class, 'login'], [CustomerLogin::class, 'customer_login'],
        ];
    }

    #[DataProvider('logins')]
    public function test_all_four_login_entrypoints_require_token_before_authentication(string $entry, string $action): void
    {
        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);
        Http::fake([self::VERIFY => Http::response(['success' => true, 'hostname' => self::HOST, 'action' => $action])]);
        $credentials = ['email' => $user->email, 'password' => 'password'];
        if (str_starts_with($entry, '/')) {
            $this->post($entry, $credentials)->assertSessionHasErrors('turnstileToken');
        } else {
            Livewire::test($entry)->set('email', $user->email)->set('password', 'password')
                ->call('login')->assertHasErrors('turnstileToken');
        }
        $this->assertGuest();
        Http::assertNothingSent();
        if (str_starts_with($entry, '/')) {
            $this->post($entry, $credentials + ['turnstile_token' => 'valid-test-token'])->assertRedirect();
        } else {
            Livewire::test($entry)->set('email', $user->email)->set('password', 'password')
                ->set('turnstileToken', 'valid-test-token')->call('login')->assertRedirect();
        }
        $this->assertAuthenticatedAs($user);
        Http::assertSentCount(1);
    }

    public function test_suspended_user_remains_ineligible_after_successful_challenge(): void
    {
        $user = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'SUSPENDED']);
        Http::fake([self::VERIFY => Http::response(['success' => true, 'hostname' => self::HOST, 'action' => 'login'])]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password', 'turnstile_token' => 'valid'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_missing_challenge_blocks_registrations_recovery_and_contact_before_writes(): void
    {
        Http::fake();
        $email = 'qa-synthetic@example.test';
        $basic = ['email' => $email, 'phone' => '03001234567'];
        $reg = $basic + ['password' => 'password123', 'password_confirmation' => 'password123'];
        Livewire::test(CustomerRegister::class)->set($reg + ['name' => 'QA Sample'])
            ->call('register')->assertHasErrors('turnstileToken');
        Livewire::test(Register::class)->set($reg + ['hallName' => 'QA Synthetic Hall', 'ownerName' => 'QA Sample'])
            ->call('register')->assertHasErrors('turnstileToken');
        Livewire::test(ForgotPassword::class)->set('email', $email)
            ->call('sendResetLink')->assertHasErrors('turnstileToken');
        Livewire::test(PublicContact::class)->set($basic + ['name' => 'QA Sample', 'message' => 'Synthetic inquiry for testing'])
            ->call('submitInquiry')->assertHasErrors('turnstileToken');
        $this->assertDatabaseMissing('users', ['email' => $email]);
        $this->assertDatabaseMissing('tenants', ['email' => $email]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $email]);
        $this->assertDatabaseMissing('contact_inquiries', ['email' => $email]);
        Http::assertNothingSent();
    }
}
