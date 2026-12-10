<?php

namespace Tests\Feature;

use App\Models\ServiceBooking;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyBookingLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_booking_limit_blocks_new_bookings_when_plan_limit_reached(): void
    {
        $plan = SubscriptionPlan::create([
            'name' => 'Limited Plan',
            'slug' => 'limited-plan-'.uniqid(),
            'price_monthly' => 1000,
            'price_yearly' => 10000,
            'max_halls' => 1,
            'max_staff' => 3,
            'max_monthly_bookings' => 1,
        ]);

        $tenant = Tenant::create([
            'name' => 'Limited Vendor',
            'slug' => 'limited-vendor-'.uniqid(),
            'email' => 'limited-vendor-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'subscription_plan_id' => $plan->id,
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);

        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);

        $this->assertTrue($tenant->fresh()->canAddMonthlyBooking());

        ServiceBooking::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'booking_reference' => 'RFQ-'.strtoupper(substr(uniqid(), -8)),
            'event_date' => now()->addDays(10)->toDateString(),
            'event_name' => 'First booking',
            'status' => 'ACCEPTED',
        ]);

        $this->assertFalse($tenant->fresh()->canAddMonthlyBooking());
    }

    public function test_unlimited_and_no_plan_tenants_are_never_blocked(): void
    {
        $tenant = Tenant::create([
            'name' => 'Free Vendor',
            'slug' => 'free-vendor-'.uniqid(),
            'email' => 'free-vendor-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);

        $this->assertTrue($tenant->fresh()->canAddMonthlyBooking());
    }

    public function test_bookings_from_previous_months_do_not_count(): void
    {
        $plan = SubscriptionPlan::create([
            'name' => 'Limited Plan 2',
            'slug' => 'limited-plan-2-'.uniqid(),
            'price_monthly' => 1000,
            'price_yearly' => 10000,
            'max_halls' => 1,
            'max_staff' => 3,
            'max_monthly_bookings' => 1,
        ]);

        $tenant = Tenant::create([
            'name' => 'Limited Vendor 2',
            'slug' => 'limited-vendor-2-'.uniqid(),
            'email' => 'limited-vendor-2-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'subscription_plan_id' => $plan->id,
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);

        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);

        $booking = ServiceBooking::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'booking_reference' => 'OLD-'.strtoupper(substr(uniqid(), -8)),
            'event_date' => now()->addDays(10)->toDateString(),
            'event_name' => 'Old month booking',
            'status' => 'ACCEPTED',
        ]);
        $booking->forceFill(['created_at' => now()->subMonthNoOverflow()->startOfMonth(), 'updated_at' => now()->subMonthNoOverflow()])->saveQuietly();

        $this->assertTrue($tenant->fresh()->canAddMonthlyBooking());
    }
}
