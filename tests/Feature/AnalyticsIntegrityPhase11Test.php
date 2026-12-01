<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Hall;
use App\Models\PageVisit;
use App\Models\User;
use App\Support\PlatformMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 11 — Admin, analytics & reporting.
 *
 * F17  metrics must come from real database rows, never fabricated fallbacks.
 * Tenant isolation and Super Admin gating of the platform console.
 */
class AnalyticsIntegrityPhase11Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function owner(): User
    {
        $hall = Hall::query()->firstOrFail();

        $owner = User::factory()->create([
            'tenant_id' => $hall->tenant_id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        $owner->assignRole('ROLE_TENANT_OWNER');

        return $owner->fresh();
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create([
            'tenant_id' => null,
            'role' => 'ROLE_SUPER_ADMIN',
            'status' => 'ACTIVE',
        ]);

        $admin->assignRole('ROLE_SUPER_ADMIN');

        return $admin->fresh();
    }

    /* ----------------------------------------------------------------- F17 */

    public function test_platform_metrics_reflect_real_page_visits(): void
    {
        PlatformMetrics::flush();
        $before = PlatformMetrics::snapshot()['totalPageVisits'];

        PageVisit::record('/analytics-one', 'public.home', null, '10.0.0.1', 'phpunit');
        PageVisit::record('/analytics-two', 'public.venues', null, '10.0.0.2', 'phpunit');

        PlatformMetrics::flush();
        $after = PlatformMetrics::snapshot()['totalPageVisits'];

        // Real rows only: the delta must equal exactly what was inserted.
        $this->assertSame($before + 2, $after);
    }

    public function test_gmv_counts_confirmed_and_completed_bookings_only(): void
    {
        $hall = Hall::query()->firstOrFail();

        $make = function (string $status, float $total, string $name) use ($hall): Booking {
            return Booking::create([
                'tenant_id' => $hall->tenant_id,
                'hall_id' => $hall->id,
                'booking_reference' => 'BK-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
                'customer_name' => $name,
                'customer_phone' => '+92 300 1234567',
                'event_type' => 'Barat',
                'event_date' => now()->addDays(120)->toDateString(),
                'slot_type' => 'EVENING',
                'guest_count' => 100,
                'grand_total' => $total,
                'advance_paid' => 0,
                'balance_due' => $total,
                'status' => $status,
            ]);
        };

        PlatformMetrics::flush();
        $gmvBefore = (float) PlatformMetrics::snapshot()['totalGmv'];

        $confirmed = $make('CONFIRMED', 111000, 'Confirmed Metric Client');

        PlatformMetrics::flush();
        $gmvAfterConfirmed = (float) PlatformMetrics::snapshot()['totalGmv'];

        // A confirmed booking adds exactly its grand total to GMV.
        $this->assertSame($gmvBefore + (float) $confirmed->grand_total, $gmvAfterConfirmed);

        $make('CANCELLED', 999000, 'Cancelled Metric Client');

        PlatformMetrics::flush();
        $gmvAfterCancelled = (float) PlatformMetrics::snapshot()['totalGmv'];

        // A cancelled booking must not move GMV at all.
        $this->assertSame($gmvAfterConfirmed, $gmvAfterCancelled);
    }

    public function test_metrics_cache_version_increments_on_flush(): void
    {
        $before = PlatformMetrics::version();

        PlatformMetrics::flush();

        $this->assertGreaterThan($before, PlatformMetrics::version());
    }

    /* ------------------------------------------------------- console gate */

    public function test_platform_console_is_super_admin_only(): void
    {
        $this->actingAs($this->owner())
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_super_admin_can_open_the_platform_console(): void
    {
        $this->actingAs($this->superAdmin())
            ->get('/admin')
            ->assertOk();
    }
}
