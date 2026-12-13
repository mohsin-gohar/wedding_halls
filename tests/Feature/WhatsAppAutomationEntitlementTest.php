<?php

namespace Tests\Feature;

use App\Http\Controllers\WhatsAppWebhookController;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppAutomationEntitlementTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(bool $whatsapp, bool $subscriptionPlan = true): Tenant
    {
        $plan = SubscriptionPlan::create([
            'name' => 'WhatsApp test '.uniqid(),
            'slug' => 'whatsapp-test-'.uniqid(),
            'price_monthly' => 1000,
            'price_weekly' => 300,
            'price_yearly' => 10000,
            'max_halls' => 1,
            'max_staff' => 3,
            'max_monthly_bookings' => 20,
            'has_whatsapp_automation' => $whatsapp,
            'is_active' => true,
        ]);

        $tenant = Tenant::create([
            'name' => 'WhatsApp Tenant '.uniqid(),
            'slug' => 'whatsapp-tenant-'.uniqid(),
            'email' => uniqid().'@example.com',
            'phone' => '+923001234567',
            'address' => 'Test',
            'subscription_plan_id' => $subscriptionPlan ? $plan->id : null,
            'subscription_status' => 'ACTIVE',
        ]);

        $tenant->setRelation('subscriptionPlan', $plan);

        return $tenant;
    }

    public function test_provider_configuration_and_plan_entitlement_are_both_required_server_side(): void
    {
        config(['platform.billing_enabled' => true]);
        Http::fake();

        $withoutPlan = $this->tenant(false);
        $withPlan = $this->tenant(true);

        $controller = new class extends WhatsAppWebhookController
        {
            public function exposeSend(string $to, string $message, ?string $tenantId = null): void
            {
                $this->sendWhatsAppMessage($to, $message, $tenantId);
            }
        };

        // No provider configured: disabled even when plan allows it.
        $controller->exposeSend('923001234567', 'test', (string) $withPlan->id);
        Http::assertNothingSent();

        config(['services.whatsapp.access_token' => 'test-token', 'services.whatsapp.phone_number_id' => '12345', 'services.whatsapp.api_version' => 'v26.0']);

        $controller->exposeSend('923001234567', 'test', (string) $withoutPlan->id);
        Http::assertNothingSent();

        $controller->exposeSend('923001234567', 'test', (string) $withPlan->id);
        Http::assertSentCount(1);
    }
}
