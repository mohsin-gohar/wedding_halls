<?php

namespace Tests\Feature;

use App\Exceptions\ServiceBookingException;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorPayout;
use App\Models\VendorWallet;
use App\Models\WalletTransaction;
use App\Services\CommissionWithholdingService;
use App\Services\ServiceBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommissionWithholdingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Safe defaults: the policy is off and zero-valued unless a test opts in.
        config()->set([
            'platform.commission.withholding_enabled' => false,
            'platform.commission.withholding_rate_percent' => 0,
            'platform.commission.withholding_cap_amount' => 0,
            'platform.commission.minimum_payout_threshold' => 0,
            'platform.commission.hold_period_days' => 0,
        ]);
    }

    public function test_disabled_policy_changes_nothing(): void
    {
        // Even with a rate configured, a disabled flag must be a total no-op.
        config()->set([
            'platform.commission.withholding_enabled' => false,
            'platform.commission.withholding_rate_percent' => 10,
        ]);

        [$wallet, $payout, $owner] = $this->makeFixtures(1000.0, 500.0);
        $service = app(CommissionWithholdingService::class);

        $this->assertFalse($service->isEnabled());
        $this->assertSame(0.0, $service->withholdForPayout($payout));
        $this->assertSame(0.0, $service->releaseForPayout($payout));
        $this->assertSame('1000.00', (string) $wallet->fresh()->balance);
        $this->assertSame(0, $this->holdTransactions($payout)->count());
        $this->assertDatabaseMissing('audit_logs', ['action' => CommissionWithholdingService::ACTION_WITHHELD]);

        // The ordinary payout path pays the full amount while the flag is off.
        app(ServiceBookingService::class)->processVendorPayout($payout, (int) $owner->id);
        $this->assertSame('PAID', $payout->fresh()->status);
        $this->assertSame('500.00', (string) $wallet->fresh()->balance);
        $this->assertSame(0, $this->holdTransactions($payout)->count());
    }

    public function test_enabled_policy_withholds_deterministic_amount_and_is_idempotent(): void
    {
        $this->enablePolicy(10, 100, 100, 7);
        [$wallet, $payout] = $this->makeFixtures(1000.0, 500.0);
        $service = app(CommissionWithholdingService::class);

        $this->assertTrue($service->isEnabled());

        // 10% of 500 = 50; the cap of 100 does not bind; 500 >= threshold 100.
        $this->assertSame(50.0, $service->calculateWithholding(500.0));
        $this->assertSame(50.0, $service->withholdForPayout($payout));
        $this->assertSame('950.00', (string) $wallet->fresh()->balance);

        $hold = $this->holdTransactions($payout)->firstOrFail();
        $this->assertSame('DEBIT', $hold->type);
        $this->assertSame('50.00', (string) $hold->amount);
        $this->assertSame('950.00', (string) $hold->balance_after);
        $this->assertSame((string) $payout->tenant_id, (string) $hold->tenant_id);
        $this->assertSame((string) $payout->id, (string) $hold->vendor_payout_id);
        $this->assertDatabaseHas('audit_logs', [
            'action' => CommissionWithholdingService::ACTION_WITHHELD,
            'entity_id' => (string) $payout->id,
        ]);

        // Replaying the same payout never withholds twice.
        $this->assertSame(0.0, $service->withholdForPayout($payout));
        $this->assertSame('950.00', (string) $wallet->fresh()->balance);
        $this->assertSame(1, $this->holdTransactions($payout)->count());
    }

    public function test_enabled_policy_pays_only_the_remainder_and_never_goes_negative(): void
    {
        $this->enablePolicy(10, 0, 100, 7);
        [$wallet, $payout, $owner] = $this->makeFixtures(1000.0, 1000.0);

        app(ServiceBookingService::class)->processVendorPayout($payout, (int) $owner->id);

        $this->assertSame('PAID', $payout->fresh()->status);
        $this->assertSame('0.00', (string) $wallet->fresh()->balance);
        $this->assertSame('100.00', (string) $this->holdTransactions($payout)->firstOrFail()->amount);

        $payoutDebit = WalletTransaction::query()
            ->where('tenant_id', $payout->tenant_id)
            ->where('vendor_payout_id', $payout->id)
            ->where('source', 'PAYOUT')
            ->where('type', 'DEBIT')
            ->firstOrFail();
        $this->assertSame('900.00', (string) $payoutDebit->amount);

        // A second processing attempt is rejected and creates no extra money.
        try {
            app(ServiceBookingService::class)->processVendorPayout($payout, (int) $owner->id);
            $this->fail('A paid payout must not be processed twice.');
        } catch (ServiceBookingException $e) {
            $this->assertStringContainsString('Only requested payouts', $e->getMessage());
        }
        $this->assertSame('0.00', (string) $wallet->fresh()->balance);
        $this->assertSame(1, $this->holdTransactions($payout)->count());
    }

    public function test_withholding_is_clamped_and_never_negative(): void
    {
        // Rate 200 is clamped to 100%; cap is 50; wallet only holds 20.
        $this->enablePolicy(200, 50, 0, 0);
        [$wallet, $payout] = $this->makeFixtures(20.0, 100.0);
        $service = app(CommissionWithholdingService::class);

        $this->assertSame(20.0, $service->withholdForPayout($payout));
        $this->assertSame('0.00', (string) $wallet->fresh()->balance);

        // Non-positive rates, amounts and balances never withhold anything.
        config()->set('platform.commission.withholding_rate_percent', -5);
        $this->assertSame(0.0, $service->calculateWithholding(100.0, 100.0));
        $this->assertSame(0.0, $service->calculateWithholding(-100.0, 100.0));
        $this->assertSame(0.0, $service->calculateWithholding(0.0, 100.0));
        $this->assertSame(0.0, $service->calculateWithholding(100.0, 0.0));

        // Negative rate cannot produce a negative wallet balance on replay.
        $this->assertSame(0.0, $service->withholdForPayout($payout));
        $this->assertSame('0.00', (string) $wallet->fresh()->balance);
        $this->assertSame(1, $this->holdTransactions($payout)->count());
    }

    public function test_release_is_idempotent_and_only_after_the_hold_period(): void
    {
        $this->enablePolicy(10, 0, 100, 7);
        [$wallet, $payout] = $this->makeFixtures(1000.0, 500.0);
        $service = app(CommissionWithholdingService::class);

        $service->withholdForPayout($payout);
        $this->assertSame('950.00', (string) $wallet->fresh()->balance);
        $this->assertSame(0.0, $service->releaseForPayout($payout));
        $this->assertSame('950.00', (string) $wallet->fresh()->balance);

        // Simulate the hold window elapsing without real sleeping.
        config()->set('platform.commission.hold_period_days', 0);

        $this->assertSame(50.0, $service->releaseForPayout($payout));
        $this->assertSame('1000.00', (string) $wallet->fresh()->balance);
        $this->assertSame(0.0, $service->releaseForPayout($payout));
        $this->assertSame('1000.00', (string) $wallet->fresh()->balance);

        $this->assertSame(1, WalletTransaction::query()
            ->where('tenant_id', $payout->tenant_id)
            ->where('reference', 'WH-'.$payout->id)
            ->where('source', CommissionWithholdingService::SOURCE_RELEASE)
            ->where('type', 'CREDIT')
            ->count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => CommissionWithholdingService::ACTION_RELEASED,
            'entity_id' => (string) $payout->id,
        ]);
    }

    private function enablePolicy(float $rate, float $cap, float $threshold, int $holdDays): void
    {
        config()->set([
            'platform.commission.withholding_enabled' => true,
            'platform.commission.withholding_rate_percent' => $rate,
            'platform.commission.withholding_cap_amount' => $cap,
            'platform.commission.minimum_payout_threshold' => $threshold,
            'platform.commission.hold_period_days' => $holdDays,
        ]);
    }

    /**
     * @return array{0: VendorWallet, 1: VendorPayout, 2: User}
     */
    private function makeFixtures(float $walletBalance, float $payoutAmount): array
    {
        $tenant = Tenant::create([
            'name' => 'Withholding Halls '.uniqid(),
            'slug' => 'withholding-'.uniqid(),
            'email' => 'withholding-'.uniqid().'@example.pk',
            'phone' => '+92 300 1112233',
            'city' => 'Lahore',
            'subscription_plan' => 'STARTER',
            'currency' => 'PKR',
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);

        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        $wallet = VendorWallet::create([
            'tenant_id' => $tenant->id,
            'user_id' => $owner->id,
            'wallet_provider' => 'BANK_TRANSFER',
            'account_id' => 'WH-'.uniqid(),
            'account_name' => 'Withholding Account',
            'balance' => $walletBalance,
            'is_primary' => true,
        ]);

        $payout = VendorPayout::create([
            'tenant_id' => $tenant->id,
            'amount' => $payoutAmount,
            'method' => 'CASH',
            'status' => 'REQUESTED',
            'reference' => 'PO-WH-'.strtoupper(substr(uniqid(), -6)),
            'requested_at' => now(),
        ]);

        return [$wallet, $payout, $owner];
    }

    private function holdTransactions(VendorPayout $payout)
    {
        return WalletTransaction::query()
            ->where('tenant_id', $payout->tenant_id)
            ->where('vendor_payout_id', $payout->id)
            ->where('source', CommissionWithholdingService::SOURCE_WITHHOLDING);
    }
}
