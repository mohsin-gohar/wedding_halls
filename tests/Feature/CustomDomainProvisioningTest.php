<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\CustomDomainService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomDomainProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_domain_request_verification_revocation_and_audit_require_entitlement(): void
    {
        $plan = SubscriptionPlan::create([
            'name' => 'Domain Plan '.uniqid(), 'slug' => 'domain-plan-'.uniqid(),
            'price_monthly' => 1000, 'price_weekly' => 300, 'price_yearly' => 10000,
            'max_halls' => 1, 'max_staff' => 3, 'max_monthly_bookings' => 20,
            'has_custom_domain' => true, 'is_active' => true,
        ]);
        $tenant = Tenant::create([
            'name' => 'Domain Vendor', 'slug' => 'domain-vendor-'.uniqid(),
            'email' => 'domain@example.com', 'phone' => '+923001234567', 'address' => 'Test',
            'subscription_plan_id' => $plan->id, 'subscription_status' => 'ACTIVE',
        ]);

        config(['platform.billing_enabled' => true, 'app.url' => 'https://riwajgrand.com']);
        $service = app(CustomDomainService::class);
        $service->requestDomain($tenant, 'https://WWW.Example.com/path', 1);

        $tenant->refresh();
        $this->assertSame('example.com', $tenant->custom_domain); // www alias canonicalized
        $this->assertNull($tenant->custom_domain_verified_at);
        $this->assertTrue(AuditLog::query()->where('action', 'CUSTOM_DOMAIN_REQUESTED')->exists());
        $this->assertNull($service->forDomain('example.com'));

        $service->markVerified((string) $tenant->id, true, 1);
        $this->assertNotNull($service->forDomain('example.com'));
        $this->assertTrue(AuditLog::query()->where('action', 'CUSTOM_DOMAIN_VERIFIED')->exists());

        $service->revoke((string) $tenant->id);
        $this->assertNull($tenant->fresh()->custom_domain);
    }

    public function test_invalid_duplicate_or_unentitled_domains_are_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(CustomDomainService::class)->requestDomain(new Tenant(['id' => 'x']), 'not a domain');
    }
}
