<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Dashboard;
use App\Livewire\HallMediaManager;
use App\Livewire\WalkInBookingModal;
use App\Models\Booking;
use App\Models\Hall;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class HallOwnerAuthAndMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_hall_owner_can_register_new_hall_and_auto_login(): void
    {
        Livewire::test(Register::class)
            ->set('hallName', 'Grand Pearl Palace')
            ->set('ownerName', 'Chaudhry Akram')
            ->set('email', 'akram@grandpearl.pk')
            ->set('phone', '+92 300 9876543')
            ->set('city', 'Faisalabad')
            ->set('capacity', 750)
            ->set('baseRent', 180000)
            ->set('password', 'secret123')
            ->set('password_confirmation', 'secret123')
            ->call('register')
            ->assertRedirect(route('hall.media'));

        $this->assertAuthenticated();
        $this->get(route('hall.media'))->assertOk()
            ->assertSee('photos are optional')
            ->assertSee('give permission in Listing Settings')
            ->assertSee('Marketplace publication requires administrator approval')
            ->assertSee(route('vendor.marketplace-listing'), false)
            ->assertDontSee('your hall goes live publicly');
        $this->get(route('vendor.marketplace-listing'))->assertOk()
            ->assertSee('eligible halls')
            ->assertSee('does not cancel bookings')
            ->assertSee('remain public via direct links');

        // Verify database records
        $this->assertDatabaseHas('tenants', [
            'name' => 'Grand Pearl Palace',
            'email' => 'akram@grandpearl.pk',
        ]);

        $this->assertDatabaseHas('halls', [
            'name' => 'Grand Pearl Palace',
            'max_capacity' => 750,
            'base_rent' => 180000,
        ]);

        $this->assertDatabaseHas('users', [
            'email' => 'akram@grandpearl.pk',
            'role' => 'ROLE_TENANT_OWNER',
        ]);
    }

    public function test_public_policy_copy_distinguishes_verification_and_marketplace_consent(): void
    {
        $this->get(route('public.policies.privacy'))->assertOk()
            ->assertSee('Marketplace discovery requires owner permission and administrator publication approval')
            ->assertSee('individually published hall pages remain public via direct links');
        $this->get(route('public.policies.terms'))->assertOk()
            ->assertSee('Marketplace discovery requires owner permission in Listing Settings and separate administrator publication approval')
            ->assertSee('Photos are optional')
            ->assertDontSee('go LIVE immediately');
    }

    public function test_hall_owner_can_login_and_logout(): void
    {
        $tenant = Tenant::first();
        $user = User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test Owner',
            'email' => 'testowner@hall.pk',
            'phone' => '+92 300 1112233',
            'role' => 'ROLE_TENANT_OWNER',
            'password' => Hash::make('password123'),
        ]);

        Livewire::test(Login::class)
            ->set('email', 'testowner@hall.pk')
            ->set('password', 'password123')
            ->call('login')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);

        // Test logout
        $response = $this->post(route('logout'));
        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_hall_owner_can_manage_photos_and_videos(): void
    {
        $tenant = Tenant::first();
        $hall = Hall::where('tenant_id', $tenant->id)->first();
        $user = User::where('tenant_id', $tenant->id)
            ->where('role', 'ROLE_TENANT_OWNER')
            ->firstOrFail();

        $this->actingAs($user);

        Livewire::test(HallMediaManager::class)
            ->set('name', 'Updated Royal Palace Hall')
            ->set('newImageUrl', 'https://images.unsplash.com/photo-1519741497674-611481863552?q=80&w=1200')
            ->call('addImage')
            ->set('newVideoUrl', 'https://www.youtube.com/watch?v=7wtfhZwyrcc')
            ->call('addVideo')
            ->call('save')
            ->assertHasNoErrors();

        $hall->refresh();
        $this->assertEquals('Updated Royal Palace Hall', $hall->name);
        $this->assertContains('https://images.unsplash.com/photo-1519741497674-611481863552?q=80&w=1200', $hall->images);
        $this->assertContains('https://www.youtube.com/embed/7wtfhZwyrcc', $hall->videos);
    }

    public function test_public_hall_showcase_renders_with_images_and_videos(): void
    {
        $hall = Hall::first();
        $response = $this->get(route('hall.showcase', $hall->slug));
        $response->assertStatus(200);
        $response->assertSee($hall->name);
        $response->assertSee('Upcoming 3-Month Shift Availability');
    }

    public function test_dashboard_is_strictly_isolated_to_owner_tenant(): void
    {
        // Tenant 1
        $tenant1 = Tenant::first();
        $hall1 = Hall::where('tenant_id', $tenant1->id)->first();
        $owner1 = User::where('tenant_id', $tenant1->id)->first();

        // Create Tenant 2
        $tenant2 = Tenant::create([
            'name' => 'Competitor Banquet',
            'slug' => 'competitor-banquet',
            'email' => 'competitor@hall.pk',
            'phone' => '+92 300 0000000',
            'subscription_plan' => 'ENTERPRISE',
            'currency' => 'PKR',
            'is_active' => true,
        ]);

        $venue2 = Venue::create([
            'tenant_id' => $tenant2->id,
            'name' => 'Competitor Venue',
            'slug' => 'competitor-venue',
            'city' => 'Lahore',
            'phone' => '+92 300 0000000',
            'email' => 'competitor@hall.pk',
            'is_active' => true,
        ]);

        $hall2 = Hall::create([
            'tenant_id' => $tenant2->id,
            'venue_id' => $venue2->id,
            'name' => 'Competitor Hall',
            'min_capacity' => 100,
            'max_capacity' => 600,
            'base_rent' => 200000,
            'is_active' => true,
        ]);

        // Create booking for Tenant 2 with huge amount
        Booking::create([
            'tenant_id' => $tenant2->id,
            'hall_id' => $hall2->id,
            'booking_reference' => 'BK-TEST-TENANT2',
            'customer_name' => 'Competitor Client',
            'customer_phone' => '+92 300 9999999',
            'event_type' => 'BARAT',
            'event_date' => now()->format('Y-m-d'),
            'slot_type' => 'NIGHT',
            'guest_count' => 500,
            'per_head_rate' => 3000,
            'hall_rent' => 200000,
            'grand_total' => 1700000,
            'advance_paid' => 500000,
            'balance_due' => 1200000,
            'status' => 'CONFIRMED',
        ]);

        // Login as Owner 1
        $this->actingAs($owner1);

        $component = Livewire::test(Dashboard::class);
        $periodBookings = $component->viewData('allPeriodBookings');

        // Verify that competitor's booking is NOT in Owner 1's dashboard
        $bookingRefs = $periodBookings->pluck('booking_reference')->toArray();
        $this->assertNotContains('BK-TEST-TENANT2', $bookingRefs);

        // Verify competitor's hall is not in Owner 1's hall list
        $halls = $component->viewData('halls')->pluck('id')->toArray();
        $this->assertNotContains($hall2->id, $halls);
    }

    public function test_walk_in_booking_modal_opens_and_renders_correctly(): void
    {
        $hall = Hall::first();
        $this->assertNotNull($hall);

        Livewire::test(WalkInBookingModal::class)
            ->call('openModalWithData')
            ->assertSet('isOpen', true)
            ->assertSee('Walk-in Reservation Wizard')
            ->assertSee('Operational Shift Slot')
            ->assertSee('Afternoon')
            ->assertSee('Evening')
            ->assertSee('Late Night')
            ->set('slot_type', 'EVENING')
            ->assertSee('Slot is 100% available for booking!')
            ->call('goToStep', 2)
            ->assertSet('step', 2)
            ->assertSee('Host Full Name')
            ->call('closeModal')
            ->assertSet('isOpen', false);
    }

    public function test_walk_in_modal_addons_calculation_uses_editable_price()
    {
        $result = Livewire::test(WalkInBookingModal::class)
            ->set('step', 3)
            ->set('per_head_rate', 2000.00)
            ->set('guest_count', 100)
            ->set('hall_rent', 110000.00)
            ->set('isStaff', false);

        // Base: catering 2000*100=200000 + rent 110000 = subtotal 310000; tax 5% = 15500; grand 325500
        $result->assertSet('addons_total', 0.00)
            ->assertSet('grand_total', 325500.00);

        // Sparklers 15000 => subtotal 325000; tax 16250; grand 341250
        $result->call('toggleAddon', 'sparklers')
            ->assertSet('addons_total', 15000.00)
            ->assertSet('grand_total', 341250.00);

        // DJ 30000 => subtotal 355000; tax 17750; grand 372750
        $result->call('toggleAddon', 'dj_lighting')
            ->assertSet('addons_total', 45000.00)
            ->assertSet('grand_total', 372750.00);

        // Uncheck sparklers => only DJ 30000 => subtotal 340000; tax 17000; grand 357000
        $result->call('toggleAddon', 'sparklers')
            ->assertSet('addons_total', 30000.00)
            ->assertSet('grand_total', 357000.00);

        // Editable price: set DJ to 25000 => addons 25000 => subtotal 335000; tax 16750; grand 351750
        $result->set('addonPrices.dj_lighting', 25000.00)
            ->assertSet('addons_total', 25000.00)
            ->assertSet('grand_total', 351750.00);
    }
}
