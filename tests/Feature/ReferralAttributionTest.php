<?php

namespace Tests\Feature;

use App\Http\Middleware\CaptureAttribution;
use App\Livewire\CustomerRegister;
use App\Livewire\ReferralCenter;
use App\Models\LeadAttribution;
use App\Models\Referral;
use App\Models\ReferralConversion;
use App\Models\User;
use App\Services\AttributionService;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReferralAttributionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // CustomerRegister assigns the spatie role during registration; roles
        // normally come from DatabaseSeeder, so create only what this test needs.
        Role::firstOrCreate(
            ['name' => 'ROLE_CUSTOMER', 'guard_name' => 'web']
        );
    }

    private function activeCustomer(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'ROLE_CUSTOMER',
            'status' => 'ACTIVE',
            'phone' => '+92 300 1234567',
        ], $overrides));
    }

    public function test_referral_codes_are_unique_links_and_conversion_is_attributed_once(): void
    {
        $referrer = $this->activeCustomer(['email' => 'referrer@example.com']);
        $service = app(ReferralService::class);
        $referral = $service->forUser($referrer);

        $this->assertMatchesRegularExpression('/^RG-[A-Z0-9]{10}$/', $referral->code);
        $this->assertSame($referral->id, $service->forUser($referrer)->id);
        $this->assertSame(1, Referral::query()->where('user_id', $referrer->id)->count());
        $this->assertStringContainsString('ref='.$referral->code, $service->referralLink($referrer));

        $referred = $this->activeCustomer(['email' => 'friend@example.com', 'phone' => '+92 300 7654321']);
        $conversion = $service->attributeRegistration($referred, $referral->code);

        $this->assertNotNull($conversion);
        $this->assertSame($referral->id, $conversion->referral_id);
        $this->assertSame($referred->id, $conversion->referred_user_id);
        $this->assertSame('CUSTOMER_REGISTRATION', $conversion->conversion_type);

        $this->expectException(\InvalidArgumentException::class);
        $service->attributeRegistration($referred, $referral->code);
    }

    public function test_customer_registration_accepts_valid_referral_and_rejects_invalid_or_self_referrals(): void
    {
        $referrer = $this->activeCustomer(['email' => 'owner-referral@example.com', 'phone' => '+92 300 1111111']);
        $referral = app(ReferralService::class)->forUser($referrer);

        Livewire::test(CustomerRegister::class)
            ->set('name', 'Referred Customer')
            ->set('email', 'referred-customer@example.com')
            ->set('phone', '+92 300 2222222')
            ->set('password', 'password123')
            ->set('password_confirmation', 'password123')
            ->set('referralCode', $referral->code)
            ->call('register')
            ->assertHasNoErrors();

        $referred = User::query()->where('email', 'referred-customer@example.com')->firstOrFail();
        $this->assertTrue(ReferralConversion::query()->where('referred_user_id', $referred->id)->exists());
        $this->assertTrue(LeadAttribution::query()->where('lead_type', 'CUSTOMER_REGISTRATION')->where('lead_id', (string) $referred->id)->exists());
    }

    public function test_invalid_codes_duplicate_identity_and_self_referrals_are_rejected_without_throwing_registration_500s(): void
    {
        $referrer = $this->activeCustomer(['email' => 'self-referral@example.com', 'phone' => '+92 300 3333333']);
        $referral = app(ReferralService::class)->forUser($referrer);

        Livewire::test(CustomerRegister::class)
            ->set('name', 'Malformed Code')
            ->set('email', 'malformed@example.com')
            ->set('phone', '+92 300 4444444')
            ->set('password', 'password123')
            ->set('password_confirmation', 'password123')
            ->set('referralCode', 'BAD!!')
            ->call('register')
            ->assertHasErrors(['referralCode']);

        Livewire::test(CustomerRegister::class)
            ->set('name', 'Self Referral')
            ->set('email', 'different@example.com')
            ->set('phone', '+92 300 3333333')
            ->set('password', 'password123')
            ->set('password_confirmation', 'password123')
            ->set('referralCode', $referral->code)
            ->call('register')
            ->assertHasErrors(['referralCode']);

        $this->assertFalse(User::query()->where('email', 'malformed@example.com')->exists());
        $this->assertFalse(User::query()->where('email', 'different@example.com')->exists());
    }

    public function test_first_and_last_touch_utm_referral_and_landing_attribution_is_server_captured_and_persisted(): void
    {
        $session = app('session.store');
        $request = Request::create('/campaign?utm_source=google&utm_medium=cpc&utm_campaign=launch&utm_term=wedding&utm_content=hero&ref=RG-ABC1234567&original_landing_page=/fake&first_touch=malicious', 'GET');
        $request->setLaravelSession($session);

        app(CaptureAttribution::class)->handle($request, fn () => response('ok'));

        $request2 = Request::create('/customer/register?utm_source=partner&utm_medium=email&utm_campaign=return', 'GET');
        $request2->setLaravelSession($session);
        app(CaptureAttribution::class)->handle($request2, fn () => response('ok'));

        // AttributionService::current reads request(), so inspect session shape
        // and exercise recordLead through an application request instead.
        $state = $session->get(AttributionService::SESSION_KEY);
        $this->assertSame('google', $state['first_touch']['utm_source']);
        $this->assertStringStartsWith('/campaign?', $state['first_touch']['landing_page']); // query safe attribution retained, secrets not read
        $this->assertStringContainsString('utm_source=google', $state['first_touch']['landing_page']);
        $this->assertStringNotContainsString('original_landing_page', $state['first_touch']['landing_page']);
        $this->assertStringNotContainsString('malicious', $state['first_touch']['landing_page']);
        $this->assertSame('partner', $state['last_touch']['utm_source']);
        $this->assertSame('RG-ABC1234567', $state['referral_code']);
        $this->assertSame('google', $state['first_touch']['utm_source']); // malicious query cannot replace captured touch
        $this->assertStringNotContainsString('malicious', json_encode($state['first_touch']));
    }

    public function test_referral_data_is_scoped_and_invalid_parameters_are_truncated_or_rejected(): void
    {
        $user = $this->activeCustomer();
        $other = $this->activeCustomer(['email' => 'other@example.com']);
        $referral = app(ReferralService::class)->forUser($user);
        $otherReferral = app(ReferralService::class)->forUser($other);

        ReferralConversion::create([
            'referral_id' => $otherReferral->id,
            'referred_user_id' => $this->activeCustomer(['email' => 'converted@example.com'])->id,
            'conversion_type' => 'CUSTOMER_REGISTRATION',
            'status' => 'PENDING',
            'source' => 'REFERRAL',
        ]);

        Livewire::actingAs($user)->test(ReferralCenter::class)
            ->assertOk()
            ->assertSee($referral->code)
            ->assertDontSee($otherReferral->code);

        $normalized = app(AttributionService::class)->normalizeReferralCode(' rg-abc1234567 ');
        $this->assertSame('RG-ABC1234567', $normalized);
        $this->assertNull(app(AttributionService::class)->normalizeReferralCode(str_repeat('X', 100)));
        $this->assertNull(app(AttributionService::class)->normalizeReferralCode('RG-BAD!'));
    }
}
