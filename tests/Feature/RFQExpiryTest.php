<?php

namespace Tests\Feature;

use App\Exceptions\ServiceBookingException;
use App\Livewire\VendorQuotesBoard;
use App\Models\RFQ;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Services\RFQService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Dedicated expiry-only coverage for the RFQ lifecycle.
 *
 * Expiry is derived from `created_at + response_deadline_days` on the model;
 * the service and the vendor board must both honour it. These scenarios are
 * intentionally isolated from the broader workflow tests so an expiry
 * regression cannot be hidden by a passing create/bid/award happy path.
 */
class RFQExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function vendorContext(): array
    {
        $category = VendorCategory::query()->where('is_active', true)->firstOrFail();

        $tenant = Tenant::create([
            'name' => 'Expiry Vendor '.uniqid(),
            'slug' => 'expiry-vendor-'.uniqid(),
            'vendor_category_id' => $category->id,
            'email' => 'expiry-'.uniqid().'@example.com',
            'phone' => '+92 300 1112233',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'verification_status' => 'APPROVED',
            'is_active' => true,
            'marketplace_visible' => true,
        ]);

        $vendor = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        $customer = User::factory()->create([
            'role' => 'ROLE_CUSTOMER',
            'status' => 'ACTIVE',
        ]);

        return [$tenant, $vendor, $customer, $category];
    }

    private function makeRfq(Tenant $tenant, User $customer, VendorCategory $category, int $deadlineDays = 7): RFQ
    {
        return RFQ::create([
            'client_id' => $customer->id,
            'tenant_id' => $tenant->id,
            'vendor_category_id' => $category->id,
            'title' => 'Expiry test quotation request',
            'event_date' => now()->addDays(30)->toDateString(),
            'city' => 'Lahore',
            'guest_count' => 100,
            'budget_range' => 'PKR 100k',
            'requirements' => 'Expiry coverage.',
            'status' => RFQ::STATUS_OPEN,
            'response_deadline_days' => $deadlineDays,
        ]);
    }

    /**
     * `created_at` is intentionally not fillable; assign it directly so the
     * backdating is actually persisted (fill()/update() would drop it).
     */
    private function backdate(RFQ $rfq, int $days): RFQ
    {
        $rfq->created_at = now()->subDays($days);
        $rfq->save();

        return $rfq->fresh();
    }

    public function test_open_rfq_is_not_expired_before_the_response_deadline(): void
    {
        [$tenant, $vendor, $customer, $category] = $this->vendorContext();
        $rfq = $this->makeRfq($tenant, $customer, $category, 7);

        $this->assertTrue($rfq->isOpen());
        $this->assertFalse($rfq->isExpired());

        // Backdating exactly to the deadline boundary must still be open.
        $boundary = $this->backdate($rfq, 7);
        $boundary->created_at = $boundary->created_at->addMinute();
        $this->assertFalse($boundary->isExpired());
    }

    public function test_open_rfq_expires_after_the_response_deadline(): void
    {
        [$tenant, $vendor, $customer, $category] = $this->vendorContext();
        $rfq = $this->makeRfq($tenant, $customer, $category, 7);

        $expired = $this->backdate($rfq, 8);

        $this->assertTrue($expired->isOpen(), 'Expiry is a derived state, not a status rewrite.');
        $this->assertTrue($expired->isExpired());
    }

    public function test_non_positive_deadline_disables_expiry_and_closed_rfqs_never_expire(): void
    {
        [$tenant, $vendor, $customer, $category] = $this->vendorContext();

        $noDeadline = $this->makeRfq($tenant, $customer, $category, 0);
        $this->assertFalse($this->backdate($noDeadline, 365)->isExpired());

        $closed = $this->makeRfq($tenant, $customer, $category, 1);
        $closed->forceFill(['status' => RFQ::STATUS_CLOSED])->save();
        $this->assertFalse($this->backdate($closed, 365)->isExpired());
    }

    public function test_service_rejects_a_bid_on_an_expired_rfq(): void
    {
        [$tenant, $vendor, $customer, $category] = $this->vendorContext();
        $rfq = $this->makeRfq($tenant, $customer, $category, 2);
        $expired = $this->backdate($rfq, 3);

        $service = app(RFQService::class);

        try {
            $service->submitBid($expired, $vendor, 5000, 'A timely proposal.');
            $this->fail('An expired quotation request must not accept new bids.');
        } catch (ServiceBookingException $exception) {
            $this->assertStringContainsString('not open for bids', $exception->getMessage());
        }

        $this->assertSame(0, $rfq->bids()->count());
    }

    public function test_vendor_board_reports_expired_state_and_counts_expired_open_requests(): void
    {
        [$tenant, $vendor, $customer, $category] = $this->vendorContext();
        $expired = $this->makeRfq($tenant, $customer, $category, 1);
        $expired = $this->backdate($expired, 2);
        $freshRfq = $this->makeRfq($tenant, $customer, $category, 7);

        $component = Livewire::actingAs($vendor)->test(VendorQuotesBoard::class);

        $this->assertSame('EXPIRED', $component->instance()->rfqState($expired));
        $this->assertNotSame('EXPIRED', $component->instance()->rfqState($freshRfq));
        $this->assertSame(1, $component->instance()->getExpiredOpenCountProperty());
    }
}
