<?php

namespace Tests\Feature;

use App\Livewire\PublicVendors;
use App\Livewire\VendorAvailabilityManager;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorAvailability;
use App\Models\VendorCategory;
use App\Services\VendorAvailabilityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VendorAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function vendor(string $categorySlug = 'photography'): array
    {
        $category = VendorCategory::query()->where('slug', $categorySlug)->firstOrFail();

        $tenant = Tenant::create([
            'name' => 'Availability Vendor '.uniqid(),
            'slug' => 'availability-vendor-'.uniqid(),
            'email' => 'availability-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'vendor_category_id' => $category->id,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
            'marketplace_visible' => true,
        ]);

        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        return [$tenant, $owner];
    }

    private function futureMonday(): Carbon
    {
        return Carbon::now()->next(Carbon::MONDAY)->startOfDay();
    }

    public function test_blocked_date_hides_vendor_from_marketplace_date_filter(): void
    {
        [$tenant] = $this->vendor();
        [$other] = $this->vendor();
        $date = $this->futureMonday()->toDateString();

        app(VendorAvailabilityService::class)->blockDate($tenant, $date, 'Booked');

        Livewire::test(PublicVendors::class)
            ->set('availableOn', $date)
            ->assertDontSee($tenant->name)
            ->assertSee($other->name);

        // Without the filter both are visible.
        Livewire::test(PublicVendors::class)
            ->assertSee($tenant->name)
            ->assertSee($other->name);
    }

    public function test_weekly_closed_day_hides_vendor_but_date_override_wins(): void
    {
        [$tenant] = $this->vendor();
        $date = $this->futureMonday();

        app(VendorAvailabilityService::class)->setWeeklyDay($tenant, Carbon::MONDAY, false);

        $blocked = Livewire::test(PublicVendors::class)->set('availableOn', $date->toDateString());
        $blocked->assertDontSee($tenant->name);

        // Explicit date override marked available wins over the weekly rule.
        VendorAvailability::create([
            'tenant_id' => $tenant->id,
            'date' => $date->toDateString(),
            'is_available' => true,
        ]);

        Livewire::test(PublicVendors::class)
            ->set('availableOn', $date->toDateString())
            ->assertSee($tenant->name);
    }

    public function test_service_precedence_and_conflicting_rows_fail_closed(): void
    {
        [$tenant] = $this->vendor();
        $date = $this->futureMonday()->toDateString();
        $service = app(VendorAvailabilityService::class);

        $this->assertTrue($service->isAvailable($tenant, $date));

        // Conflicting explicit rows: one block wins.
        VendorAvailability::create(['tenant_id' => $tenant->id, 'date' => $date, 'is_available' => true]);
        VendorAvailability::create(['tenant_id' => $tenant->id, 'date' => $date, 'is_available' => false]);

        $this->assertFalse($service->isAvailable($tenant, $date));
        $this->assertContains((string) $tenant->id, $service->blockedVendorIds($date));
    }

    public function test_manager_saves_weekly_blocks_and_unblocks_dates(): void
    {
        [$tenant, $owner] = $this->vendor();
        $date = $this->futureMonday()->toDateString();

        Livewire::actingAs($owner)
            ->test(VendorAvailabilityManager::class)
            ->assertOk()
            ->set('weekly.'.Carbon::MONDAY, false)
            ->call('saveWeekly')
            ->assertSet('errorMessage', null)
            ->set('blockDate', $date)
            ->set('blockNote', 'Fully booked')
            ->call('block')
            ->assertSet('errorMessage', null);

        $this->assertTrue(VendorAvailability::query()
            ->where('tenant_id', $tenant->id)
            ->whereNull('date')
            ->where('day_of_week', Carbon::MONDAY)
            ->where('is_available', false)
            ->exists());

        $this->assertTrue(VendorAvailability::query()
            ->where('tenant_id', $tenant->id)
            ->whereDate('date', $date)
            ->where('is_available', false)
            ->exists());

        Livewire::actingAs($owner)
            ->test(VendorAvailabilityManager::class)
            ->call('unblock', $date);

        $this->assertFalse(VendorAvailability::query()
            ->where('tenant_id', $tenant->id)
            ->whereDate('date', $date)
            ->exists());
    }

    public function test_past_block_date_is_rejected_and_customers_are_forbidden(): void
    {
        [$tenant, $owner] = $this->vendor();

        Livewire::actingAs($owner)
            ->test(VendorAvailabilityManager::class)
            ->set('blockDate', now()->subDay()->toDateString())
            ->call('block')
            ->assertHasErrors(['blockDate']);

        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);
        Livewire::actingAs($customer)->test(VendorAvailabilityManager::class)->assertStatus(403);
    }
}
