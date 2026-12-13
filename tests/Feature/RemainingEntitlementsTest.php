<?php

namespace Tests\Feature;

use App\Models\Hall;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RemainingEntitlementsTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(array $planAttributes = []): Tenant
    {
        $plan = SubscriptionPlan::create(array_merge([
            'name' => 'Entitlement '.uniqid(),
            'slug' => 'entitlement-'.uniqid(),
            'price_monthly' => 1000,
            'price_weekly' => 300,
            'price_yearly' => 10000,
            'max_halls' => 1,
            'max_staff' => 3,
            'max_monthly_bookings' => 20,
            'max_employees' => -1,
            'max_hall_media' => -1,
            'is_active' => true,
        ], $planAttributes));

        $tenant = Tenant::create([
            'name' => 'Entitlement Tenant '.uniqid(),
            'slug' => 'entitlement-tenant-'.uniqid(),
            'email' => uniqid().'@example.com',
            'phone' => '+923001234567',
            'address' => 'Test',
            'subscription_plan_id' => $plan->id,
            'subscription_status' => 'ACTIVE',
        ]);
        $tenant->setRelation('subscriptionPlan', $plan);

        return $tenant;
    }

    public function test_separate_max_employees_is_enforced_and_distinct_from_staff_login_limit(): void
    {
        $tenant = $this->tenant(['max_employees' => 1, 'max_staff' => 3]);
        $this->assertTrue($tenant->canAddEmployee());

        User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ROLE_MANAGER', 'status' => 'ACTIVE']);
        $this->assertFalse($tenant->fresh()->canAddEmployee());
        $this->assertTrue($tenant->fresh()->canAddStaff());
    }

    public function test_hall_media_portfolio_limit_counts_images_and_videos_across_halls(): void
    {
        $tenant = $this->tenant(['max_hall_media' => 2]);
        $venue = Venue::create(['tenant_id' => $tenant->id, 'name' => 'Venue', 'slug' => 'venue-'.uniqid(), 'city' => 'Lahore', 'address' => 'Test', 'is_active' => true]);
        Hall::create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'name' => 'Hall',
            'images' => ['https://example.com/a.jpg'],
            'videos' => ['https://example.com/a.mp4'],
            'is_active' => true,
        ]);

        $this->assertTrue($tenant->canAddHallMedia(0));
        $this->assertFalse($tenant->canAddHallMedia(1));
    }

    public function test_support_level_and_custom_domain_and_whatsapp_fields_are_real_entitlements(): void
    {
        $tenant = $this->tenant(['support_level' => 'priority', 'has_custom_domain' => true, 'has_whatsapp_automation' => true]);
        $plan = $tenant->subscriptionPlan;
        $plan->support_level = 'priority';
        $plan->has_custom_domain = true;
        $plan->has_whatsapp_automation = true;

        config(['platform.billing_enabled' => true]);
        $this->assertSame('HIGH', $tenant->maxSupportPriority());
        $this->assertTrue($tenant->planAllows('custom_domain'));
        $this->assertTrue($tenant->planAllows('whatsapp_automation'));
    }
}
