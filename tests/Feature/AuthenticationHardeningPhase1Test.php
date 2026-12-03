<?php

namespace Tests\Feature;

use App\Livewire\Auth\TwoFactorAuthComponent;
use App\Livewire\PublicGuestRsvp;
use App\Models\Booking;
use App\Models\GuestRsvp;
use App\Models\Hall;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Phase 1 — Security & Authentication regression coverage.
 *
 * F10 re-enrolment without re-authentication
 * F11 2FA session flag not bound to the user
 * F12 recovery-code concurrent replay
 * F13 public RSVP leaks private invitation data by phone
 * F14 demo credentials rendered on public login pages
 */
class AuthenticationHardeningPhase1Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function ownerWithTwoFactor(): User
    {
        $hall = Hall::query()->firstOrFail();

        $owner = User::factory()->create([
            'tenant_id' => $hall->tenant_id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
            'two_factor_enabled' => true,
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ]);

        $owner->assignRole('ROLE_TENANT_OWNER');

        return $owner->fresh();
    }

    /* ------------------------------------------------------------------ F14 */

    public function test_demo_credentials_are_not_rendered_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('admin@riwajgrand.com')
            ->assertDontSee('admin1235')
            ->assertDontSee('customer@example.com');
    }

    public function test_demo_credentials_remain_available_outside_production(): void
    {
        $this->app['env'] = 'local';

        $this->get('/login')
            ->assertOk()
            ->assertSee('admin@riwajgrand.com');
    }

    public function test_customer_login_page_also_hides_demo_credentials_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/customer/login')
            ->assertOk()
            ->assertDontSee('admin@riwajgrand.com');
    }

    /* ------------------------------------------------------------------ F11 */

    public function test_two_factor_session_flag_must_match_the_authenticated_user(): void
    {
        $owner = $this->ownerWithTwoFactor();
        $intruder = User::factory()->create([
            'tenant_id' => $owner->tenant_id,
            'role' => 'ROLE_ACCOUNTANT',
            'status' => 'ACTIVE',
        ]);

        // A flag cleared for a different user must not unlock this account.
        session(['2fa_verified' => $intruder->id]);

        $response = $this->actingAs($owner)->get('/dashboard');

        $response->assertStatus(302);
        $this->assertStringContainsString('/2fa/verify', (string) $response->headers->get('Location'));
    }

    public function test_two_factor_session_flag_for_the_same_user_allows_access(): void
    {
        $owner = $this->ownerWithTwoFactor();

        session(['2fa_verified' => $owner->id]);

        $this->actingAs($owner)
            ->get('/dashboard')
            ->assertOk();
    }

    /* ------------------------------------------------------------------ F10 */

    public function test_reenrolment_without_the_current_password_is_rejected(): void
    {
        $owner = $this->ownerWithTwoFactor();
        $originalSecret = $owner->two_factor_secret;

        $secret = (new Google2FA)->generateSecretKey();

        Livewire::actingAs($owner)
            ->test(TwoFactorAuthComponent::class)
            ->set('secret', $secret)
            ->set('code', (new Google2FA)->getCurrentOtp($secret))
            ->call('enableTwoFactor')
            ->assertHasErrors(['password']);

        $this->assertSame($originalSecret, $owner->fresh()->two_factor_secret);
        $this->assertTrue((bool) $owner->fresh()->two_factor_enabled);
    }

    public function test_reenrolment_with_the_correct_password_rotates_the_secret(): void
    {
        $owner = $this->ownerWithTwoFactor();

        $secret = (new Google2FA)->generateSecretKey();

        Livewire::actingAs($owner)
            ->test(TwoFactorAuthComponent::class)
            ->set('secret', $secret)
            ->set('code', (new Google2FA)->getCurrentOtp($secret))
            ->set('password', 'password')
            ->call('enableTwoFactor')
            ->assertHasNoErrors();

        $this->assertSame($secret, $owner->fresh()->two_factor_secret);
        $this->assertSame($owner->id, session('2fa_verified'));
    }

    /* ------------------------------------------------------------------ F12 */

    public function test_recovery_code_is_single_use(): void
    {
        $owner = $this->ownerWithTwoFactor();
        $code = 'ABCD-1234';

        $owner->forceFill(['two_factor_recovery_codes' => [hash('sha256', $code)]])->save();

        Livewire::actingAs($owner)
            ->test(TwoFactorAuthComponent::class)
            ->set('code', $code)
            ->call('verifyTwoFactor')
            ->assertRedirect();

        $this->assertSame([], $owner->fresh()->two_factor_recovery_codes);

        // Replaying the same code must fail.
        Livewire::actingAs($owner)
            ->test(TwoFactorAuthComponent::class)
            ->set('code', $code)
            ->call('verifyTwoFactor')
            ->assertSet('errorMessage', 'That recovery code is not valid or has already been used.');
    }

    public function test_unknown_recovery_code_does_not_mutate_stored_codes(): void
    {
        $owner = $this->ownerWithTwoFactor();
        $stored = [hash('sha256', 'WXYZ-9876')];

        $owner->forceFill(['two_factor_recovery_codes' => $stored])->save();

        Livewire::actingAs($owner)
            ->test(TwoFactorAuthComponent::class)
            ->set('code', 'NOPE-0000')
            ->call('verifyTwoFactor');

        $this->assertSame($stored, $owner->fresh()->two_factor_recovery_codes);
    }

    /* ------------------------------------------------------------------ F13 */

    public function test_rsvp_lookup_never_renders_private_invitation_details(): void
    {
        $booking = Booking::query()->firstOrFail();

        $rsvp = GuestRsvp::create([
            'tenant_id' => $booking->tenant_id,
            'booking_id' => $booking->id,
            'guest_name' => 'Secret Guest 424242',
            'phone' => '+923009998888',
            'attending_count' => 2,
            'rsvp_status' => 'ATTENDING',
        ]);

        Livewire::test(PublicGuestRsvp::class)
            ->set('phone', '+923009998888')
            ->call('searchInvitation')
            ->assertSet('foundRsvpId', $rsvp->id)
            ->assertDontSee('Secret Guest 424242')
            ->assertDontSee((string) ($booking->customer_name ?? ''));
    }

    public function test_rsvp_lookup_stores_only_the_id_client_side(): void
    {
        $booking = Booking::query()->firstOrFail();

        $rsvp = GuestRsvp::create([
            'tenant_id' => $booking->tenant_id,
            'booking_id' => $booking->id,
            'guest_name' => 'Another Secret Guest',
            'phone' => '+923007776666',
            'attending_count' => 1,
            'rsvp_status' => 'ATTENDING',
        ]);

        $component = Livewire::test(PublicGuestRsvp::class)
            ->set('phone', '+923007776666')
            ->call('searchInvitation');

        $component->assertSet('foundRsvpId', $rsvp->id);

        // The invitation model is no longer a client-side property.
        $this->assertArrayNotHasKey('foundRsvp', $component->effects['properties'] ?? []);
        $this->assertArrayNotHasKey('foundRsvp', (array) ($component->snapshot['memo']['data'] ?? []));
    }

    public function test_rsvp_submission_still_persists_for_the_verified_guest(): void
    {
        $booking = Booking::query()->firstOrFail();

        $rsvp = GuestRsvp::create([
            'tenant_id' => $booking->tenant_id,
            'booking_id' => $booking->id,
            'guest_name' => 'Verified Guest',
            'phone' => '+923005554444',
            'attending_count' => 2,
            'rsvp_status' => 'ATTENDING',
        ]);

        Livewire::test(PublicGuestRsvp::class)
            ->set('phone', '+923005554444')
            ->call('searchInvitation')
            ->set('statusResponse', 'DECLINED')
            ->call('submitRsvp')
            ->assertSet('isSubmitted', true);

        $this->assertSame('DECLINED', $rsvp->fresh()->rsvp_status);
        $this->assertSame(0, (int) $rsvp->fresh()->attending_count);
    }
}
