<?php

namespace Tests\Feature;

use App\Livewire\CommissionCollections;
use App\Models\CommissionCollection;
use App\Models\ServiceBooking;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CommissionCollectionService;
use App\Services\PlatformRevenueService;
use App\Support\CashOnlyPayments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CommissionCollectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function tenant(string $name = 'Commission Vendor'): Tenant
    {
        return Tenant::create([
            'name' => $name.' '.uniqid(),
            'slug' => 'commission-vendor-'.uniqid(),
            'email' => 'commission-vendor-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'verification_status' => 'APPROVED',
            'is_active' => true,
        ]);
    }

    private function financeUser(): User
    {
        $user = User::factory()->create([
            'role' => 'ROLE_PLATFORM_FINANCE',
            'status' => 'ACTIVE',
            'tenant_id' => null,
        ]);
        $user->assignRole('ROLE_PLATFORM_FINANCE');

        return $user->fresh();
    }

    public function test_record_verify_reject_lifecycle_and_totals(): void
    {
        $tenant = $this->tenant();
        $recorder = User::factory()->create(['role' => 'ROLE_PLATFORM_FINANCE', 'status' => 'ACTIVE', 'tenant_id' => null]);
        $service = app(CommissionCollectionService::class);

        $a = $service->record((string) $tenant->id, 1000.00, 'RCP-1', 'June commission', (int) $recorder->id);
        $b = $service->record((string) $tenant->id, 500.00, 'RCP-2');

        $this->assertSame(CommissionCollection::STATUS_PENDING, $a->status);
        $this->assertSame(CashOnlyPayments::CASH, $a->payment_method);
        $this->assertSame(0.0, $service->verifiedTotal());
        $this->assertSame(1500.0, $service->pendingTotal());

        $service->verify((string) $a->id, (int) $recorder->id);
        $this->assertSame(1000.0, $service->verifiedTotal());
        $this->assertSame(500.0, $service->pendingTotal());

        $service->reject((string) $b->id, (int) $recorder->id, 'Reference not found');
        $this->assertSame(1000.0, $service->verifiedTotal());
        $this->assertSame(0.0, $service->pendingTotal());

        // verifying an already-verified record is an idempotent replay
        $service->verify((string) $a->id, (int) $recorder->id);
        $this->assertSame(1000.0, $service->verifiedTotal());

        // verified money cannot simply be rejected
        $this->expectException(\InvalidArgumentException::class);
        $service->reject((string) $a->id, (int) $recorder->id);
    }

    public function test_duplicate_reference_replay_returns_existing_and_never_double_counts(): void
    {
        $tenant = $this->tenant();
        $user = User::factory()->create(['role' => 'ROLE_PLATFORM_FINANCE', 'status' => 'ACTIVE', 'tenant_id' => null]);
        $service = app(CommissionCollectionService::class);

        $first = $service->record((string) $tenant->id, 750.00, 'DUP-REF');
        $replay = $service->record((string) $tenant->id, 750.00, 'DUP-REF');

        $this->assertSame((string) $first->id, (string) $replay->id);
        $this->assertSame(1, CommissionCollection::query()->where('transaction_reference', 'DUP-REF')->count());

        $service->verify((string) $first->id, (int) $user->id);
        // Replay after verification returns the verified canonical record.
        $replay = $service->record((string) $tenant->id, 750.00, 'DUP-REF');
        $this->assertSame((string) $first->id, (string) $replay->id);
        $this->assertSame(750.0, $service->verifiedTotal());
    }

    public function test_cash_only_and_positive_amount_enforcement(): void
    {
        $tenant = $this->tenant();
        $service = app(CommissionCollectionService::class);

        try {
            $service->record((string) $tenant->id, 100.00, null, null, null, null, 'CHEQUE');
            $this->fail('Non-cash payment method should be rejected.');
        } catch (\InvalidArgumentException $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $service->record((string) $tenant->id, -50.00);
    }

    public function test_model_rejects_non_cash_method_at_model_boundary(): void
    {
        $tenant = $this->tenant();

        $this->expectException(\InvalidArgumentException::class);
        CommissionCollection::create([
            'tenant_id' => $tenant->id,
            'amount' => 100,
            'payment_method' => 'BANK_TRANSFER',
        ]);
    }

    public function test_only_authorized_finance_staff_can_open_and_manage(): void
    {
        // Guest / unauthorized
        Livewire::test(CommissionCollections::class)->assertStatus(403);

        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);
        $customer->assignRole('ROLE_CUSTOMER');
        Livewire::actingAs($customer->fresh())->test(CommissionCollections::class)->assertStatus(403);

        $finance = $this->financeUser();
        $tenant = $this->tenant();

        Livewire::actingAs($finance)
            ->test(CommissionCollections::class)
            ->assertOk()
            ->set('tenantId', (string) $tenant->id)
            ->set('amount', '250.50')
            ->set('transactionReference', 'LIVE-1')
            ->call('record')
            ->assertHasNoErrors();

        $collection = CommissionCollection::query()->where('transaction_reference', 'LIVE-1')->firstOrFail();

        Livewire::actingAs($finance)
            ->test(CommissionCollections::class)
            ->call('verify', (string) $collection->id)
            ->assertOk();

        $this->assertSame(CommissionCollection::STATUS_VERIFIED, $collection->fresh()->status);

        // Platform finance totals reflect the verified cash.
        $summary = app(PlatformRevenueService::class)->summary();
        $this->assertSame(250.50, $summary['commissionCollected']);
    }

    public function test_verified_commission_can_be_reversed_with_audit_trail(): void
    {
        $tenant = $this->tenant();
        $user = User::factory()->create(['role' => 'ROLE_PLATFORM_FINANCE', 'status' => 'ACTIVE', 'tenant_id' => null]);
        $service = app(CommissionCollectionService::class);

        $row = $service->record((string) $tenant->id, 400.00, 'REV-1', null, (int) $user->id);
        $service->verify((string) $row->id, (int) $user->id);
        $this->assertSame(400.0, $service->verifiedTotal());

        $reversed = $service->reverse((string) $row->id, (int) $user->id, 'Cash never received');
        $this->assertSame(CommissionCollection::STATUS_REVERSED, $reversed->status);
        $this->assertSame(0.0, $service->verifiedTotal());
        $this->assertNotNull($reversed->reversed_at);

        // Idempotent replay.
        $service->reverse((string) $row->id, (int) $user->id);
        $this->assertSame(0.0, $service->verifiedTotal());

        $this->assertDatabaseHas('audit_logs', ['action' => 'COMMISSION_COLLECTION_RECORDED', 'entity_id' => (string) $row->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'COMMISSION_COLLECTION_VERIFIED', 'entity_id' => (string) $row->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'COMMISSION_COLLECTION_REVERSED', 'entity_id' => (string) $row->id]);

        // A pending receipt cannot be reversed.
        $pending = $service->record((string) $tenant->id, 50.00, 'REV-2');
        $this->expectException(\InvalidArgumentException::class);
        $service->reverse((string) $pending->id, (int) $user->id);
    }

    public function test_reused_reference_with_different_amount_is_a_controlled_conflict(): void
    {
        $tenant = $this->tenant();
        $service = app(CommissionCollectionService::class);

        $service->record((string) $tenant->id, 500.00, 'CONFLICT-REF');

        $this->expectException(\InvalidArgumentException::class);
        $service->record((string) $tenant->id, 700.00, 'CONFLICT-REF');
    }

    public function test_rejected_or_reversed_reference_cannot_be_reused(): void
    {
        $tenant = $this->tenant();
        $user = User::factory()->create(['role' => 'ROLE_PLATFORM_FINANCE', 'status' => 'ACTIVE', 'tenant_id' => null]);
        $service = app(CommissionCollectionService::class);

        $row = $service->record((string) $tenant->id, 500.00, 'REJECTED-REF');
        $service->reject((string) $row->id, (int) $user->id, 'Invalid receipt');

        try {
            $service->record((string) $tenant->id, 500.00, 'REJECTED-REF');
            $this->fail('A rejected reference must not be silently reused.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('new reference', $e->getMessage());
        }
    }

    public function test_revenue_service_separates_figures_and_never_counts_gmv_as_platform_income(): void
    {
        $tenant = $this->tenant();
        $user = User::factory()->create(['role' => 'ROLE_PLATFORM_FINANCE', 'status' => 'ACTIVE', 'tenant_id' => null]);

        $revenue = app(PlatformRevenueService::class);
        $baseline = $revenue->summary();

        // A large confirmed booking increases GMV but never platform income.
        ServiceBooking::create([
            'tenant_id' => $tenant->id,
            'customer_id' => $user->id,
            'booking_reference' => 'GMV-'.strtoupper(substr(uniqid(), -8)),
            'event_date' => now()->addDays(10)->toDateString(),
            'event_name' => 'Large booking',
            'quoted_amount' => 999999.00,
            'status' => 'ACCEPTED',
            'payment_status' => 'UNPAID',
        ]);

        $withGmv = $revenue->summary();
        $this->assertSame(round($baseline['gmv'] + 999999.00, 2), round($withGmv['gmv'], 2));
        $this->assertSame($baseline['netPlatformRevenue'], $withGmv['netPlatformRevenue']);
        $this->assertSame($baseline['commissionEarned'], $withGmv['commissionEarned']);
        $this->assertSame($baseline['vendorGrossEarnings'], $withGmv['vendorGrossEarnings']);

        // Verified commission cash + pending commission are separate.
        $service = app(CommissionCollectionService::class);
        $v = $service->record((string) $tenant->id, 800.00, 'R1');
        $service->verify((string) $v->id, (int) $user->id);
        $service->record((string) $tenant->id, 300.00, 'R2');

        $summary = $revenue->summary();
        $this->assertSame(round($baseline['commissionCollected'] + 800.0, 2), round($summary['commissionCollected'], 2));
        $this->assertSame(round($baseline['commissionPendingCollection'] + 300.0, 2), round($summary['commissionPendingCollection'], 2));
        // Verified commission cash is real platform income; nothing else inflates it.
        $this->assertSame(round($baseline['netPlatformRevenue'] + 800.0, 2), round($summary['netPlatformRevenue'], 2));
    }
}
