<?php

namespace Tests\Feature;

use App\Livewire\AdminDashboard;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionProrationCredit;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SubscriptionProrationService;
use App\Services\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Subscription proration is strictly opt-in. These tests are self-contained:
 * every fixture is created locally and the shipped disabled default is
 * asserted before any test enables the feature.
 */
class SubscriptionProrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertFalse((bool) config('subscription.proration.enabled'), 'Proration must ship disabled by default.');
    }

    private function plan(string $name, float $monthly): SubscriptionPlan
    {
        return SubscriptionPlan::create([
            'name' => $name.' '.uniqid(),
            'slug' => 'proration-'.uniqid(),
            'price_monthly' => $monthly,
            'price_weekly' => round($monthly / 4, 2),
            'price_yearly' => $monthly * 12,
            'max_halls' => 1,
            'max_staff' => 3,
            'max_monthly_bookings' => 20,
        ]);
    }

    private function tenant(SubscriptionPlan $plan): Tenant
    {
        return Tenant::create([
            'name' => 'Proration Vendor '.uniqid(),
            'slug' => 'proration-vendor-'.uniqid(),
            'email' => 'proration-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'subscription_plan_id' => $plan->id,
            'subscription_plan' => $plan->name,
            'billing_cycle' => 'MONTHLY',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => Carbon::create(2026, 1, 31, 0, 0, 0, 'UTC'),
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);
    }

    public function test_disabled_by_default_computes_no_credit_and_writes_no_ledger_row(): void
    {
        $plan = $this->plan('Disabled Plan', 10000);
        $tenant = $this->tenant($plan);
        $start = Carbon::create(2026, 1, 1, 0, 0, 0, 'UTC');
        $end = $start->copy()->addDays(30);
        $change = $start->copy()->addDays(10);

        $result = app(SubscriptionProrationService::class)->creditForChange(
            $plan,
            'MONTHLY',
            $start,
            $end,
            $change,
            $change->copy()->addDays(30),
            null,
            $tenant->id
        );

        $this->assertFalse($result['enabled']);
        $this->assertSame(0, $result['credit_minor']);
        $this->assertSame(0.0, $result['credit']);
        $this->assertSame('disabled_or_incomplete', $result['reason']);
        $this->assertSame(0, SubscriptionProrationCredit::count());
    }

    public function test_disabled_by_default_preserves_existing_plan_change_money_behavior(): void
    {
        config(['platform.billing_enabled' => true]);

        $old = $this->plan('Legacy Old', 4000);
        $new = $this->plan('Legacy New', 12000);
        $tenant = $this->tenant($old);
        $originalExpiry = $tenant->subscription_expires_at->toDateTimeString();

        $payment = app(SubscriptionService::class)->upgradeSubscription($tenant, $new, 'CASH', 'PRORATION-OFF-1');

        $this->assertNotNull($payment);
        $this->assertEqualsWithDelta(12000.0, (float) $payment->amount, 0.01, 'Charge stays exactly the new plan price.');
        $this->assertSame($old->id, $tenant->fresh()->subscription_plan_id, 'Plan is not applied before cash approval.');
        $this->assertSame($originalExpiry, $tenant->fresh()->subscription_expires_at->toDateTimeString());
        $this->assertSame(0, SubscriptionProrationCredit::count(), 'No credit ledger row while disabled.');
    }

    public function test_enabled_computes_deterministic_credit_for_a_mid_cycle_change_and_is_idempotent(): void
    {
        config([
            'subscription.proration.enabled' => true,
            'subscription.proration.credit_rounding' => 2,
            'subscription.proration.minimum_charge' => 0,
        ]);

        $plan = $this->plan('Mid Cycle', 10000);
        $tenant = $this->tenant($plan);
        $start = Carbon::create(2026, 1, 1, 0, 0, 0, 'UTC');
        $end = $start->copy()->addDays(30);
        $change = $start->copy()->addDays(10);
        $newEnd = $change->copy()->addDays(30);

        $service = app(SubscriptionProrationService::class);
        $args = [$plan, 'MONTHLY', $start, $end, $change, $newEnd, null, $tenant->id];

        $result = $service->creditForChange(...$args);

        // 20 of 30 days of the paid period are covered twice.
        // 10000.00 PKR => 1,000,000 minor units; 1,000,000 * 20/30 = 666,667.
        $this->assertTrue($result['enabled']);
        $this->assertSame(1000000, $result['rate_minor']);
        $this->assertSame(20 * 86400, $result['overlap_seconds']);
        $this->assertSame(30 * 86400, $result['period_seconds']);
        $this->assertSame(666667, $result['credit_minor']);
        $this->assertEqualsWithDelta(6666.67, $result['credit'], 0.001);
        $this->assertTrue($result['created']);

        $this->assertSame(1, SubscriptionProrationCredit::count());
        $ledger = SubscriptionProrationCredit::firstOrFail();
        $this->assertSame(666667, $ledger->credit_minor);
        $this->assertEqualsWithDelta(6666.67, (float) $ledger->credit, 0.001);
        $this->assertSame($tenant->id, $ledger->tenant_id);

        $replay = $service->creditForChange(...$args);
        $this->assertSame(666667, $replay['credit_minor']);
        $this->assertFalse($replay['created'], 'Replaying the same change must not create a second credit.');
        $this->assertSame(1, SubscriptionProrationCredit::count());
    }

    public function test_credit_is_never_negative_for_deferred_or_invalid_periods(): void
    {
        config(['subscription.proration.enabled' => true]);

        $plan = $this->plan('No Credit', 10000);
        $tenant = $this->tenant($plan);
        $start = Carbon::create(2026, 2, 1, 0, 0, 0, 'UTC');
        $end = $start->copy()->addDays(30);
        $service = app(SubscriptionProrationService::class);

        // Deferred activation (the legacy flow): the new period starts when
        // the old one ends, so no time was paid for twice.
        $deferred = $service->creditForChange($plan, 'MONTHLY', $start, $end, $end, $end->copy()->addDays(30), null, $tenant->id);
        $this->assertSame(0, $deferred['credit_minor']);
        $this->assertGreaterThanOrEqual(0, $deferred['credit']);
        $this->assertSame('no_overlap', $deferred['reason']);

        // Reversed boundaries must not produce a negative overlap/credit.
        $reversed = $service->creditForChange($plan, 'MONTHLY', $start, $end, $end->copy()->addDays(5), $start->copy()->addDays(2), null, $tenant->id);
        $this->assertSame(0, $reversed['credit_minor']);
        $this->assertGreaterThanOrEqual(0, $reversed['credit']);

        // A zero-priced plan yields no rate and therefore no credit.
        $free = $this->plan('Zero Rate', 0);
        $freeResult = $service->creditForChange($free, 'MONTHLY', $start, $end, $start->copy()->addDays(10), $end, null, $tenant->id);
        $this->assertSame(0, $freeResult['credit_minor']);
        $this->assertGreaterThanOrEqual(0, $freeResult['credit']);

        $this->assertSame(0, SubscriptionProrationCredit::count());
    }

    public function test_credit_rounding_policy_is_applied_in_minor_units(): void
    {
        config([
            'subscription.proration.enabled' => true,
            'subscription.proration.credit_rounding' => 0,
            'subscription.proration.minimum_charge' => 0,
        ]);

        $plan = $this->plan('Rounded', 10000);
        $tenant = $this->tenant($plan);
        $start = Carbon::create(2026, 3, 1, 0, 0, 0, 'UTC');
        $end = $start->copy()->addDays(30);
        $change = $start->copy()->addDays(10);

        $result = app(SubscriptionProrationService::class)->creditForChange(
            $plan,
            'MONTHLY',
            $start,
            $end,
            $change,
            $change->copy()->addDays(30),
            null,
            $tenant->id
        );

        // 666,667 minor units rounded to whole rupees => 666,700 minor units.
        $this->assertSame(0, $result['rounding_decimals']);
        $this->assertSame(666700, $result['credit_minor']);
        $this->assertEqualsWithDelta(6667.0, $result['credit'], 0.001);
    }

    public function test_enabled_approval_flow_applies_plan_without_inventing_a_deferred_credit(): void
    {
        config([
            'platform.billing_enabled' => true,
            'subscription.proration.enabled' => true,
            'subscription.proration.minimum_charge' => 0,
        ]);

        $old = $this->plan('Approval Old', 4000);
        $new = $this->plan('Approval New', 12000);
        $tenant = $this->tenant($old);
        User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        $payment = app(SubscriptionService::class)->upgradeSubscription($tenant, $new, 'CASH', 'PRORATION-ON-1');
        $admin = User::factory()->create([
            'tenant_id' => null,
            'role' => 'ROLE_SUPER_ADMIN',
            'status' => 'ACTIVE',
        ]);

        Livewire::actingAs($admin)
            ->test(AdminDashboard::class)
            ->call('approveSubscriptionPayment', (string) $payment->id);

        $this->assertSame($new->id, $tenant->fresh()->subscription_plan_id);
        $this->assertSame('APPROVED', SubscriptionPayment::query()->findOrFail($payment->id)->status);
        $this->assertEqualsWithDelta(12000.0, (float) $payment->fresh()->amount, 0.01, 'Approval never rewrites the charged amount.');
        $this->assertSame(0, SubscriptionProrationCredit::count(), 'Deferred activation has no overlapping time, so no credit is invented.');
    }

    public function test_net_amount_due_respects_disabled_switch_and_minimum_charge_floor(): void
    {
        $service = app(SubscriptionProrationService::class);

        $this->assertEqualsWithDelta(12000.0, $service->netAmountDue(12000.0, 666667), 0.001);

        config([
            'subscription.proration.enabled' => true,
            'subscription.proration.minimum_charge' => 0,
        ]);
        $this->assertEqualsWithDelta(5333.33, $service->netAmountDue(12000.0, 666667), 0.01);

        config(['subscription.proration.minimum_charge' => 10000]);
        $this->assertEqualsWithDelta(10000.0, $service->netAmountDue(12000.0, 666667), 0.01, 'Credit is capped at the minimum-charge floor.');

        config(['subscription.proration.minimum_charge' => 15000]);
        $this->assertEqualsWithDelta(12000.0, $service->netAmountDue(12000.0, 666667), 0.01, 'A floor above the charge never increases it.');
    }
}
