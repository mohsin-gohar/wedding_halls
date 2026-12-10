<?php

namespace Tests\Feature;

use App\Exceptions\ServiceBookingException;
use App\Livewire\CustomerDashboard;
use App\Models\RFQ;
use App\Models\RFQBid;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Services\ServiceBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerRejectQuoteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);
    }

    private function makeRfq(User $client): RFQ
    {
        $category = VendorCategory::query()->where('slug', 'catering')->firstOrFail();
        $vendor = Tenant::query()->where('vendor_category_id', $category->id)->where('marketplace_visible', true)->firstOrFail();

        return RFQ::create([
            'client_id' => $client->id,
            'tenant_id' => $vendor->id,
            'vendor_category_id' => $vendor->vendor_category_id,
            'title' => 'Walima photography',
            'event_date' => now()->addDays(45)->toDateString(),
            'city' => 'Lahore',
            'guest_count' => 250,
            'budget_range' => 'PKR 300k - 500k',
            'requirements' => 'Coverage.',
            'status' => 'OPEN',
        ]);
    }

    private function makeBid(RFQ $rfq, float $amount, string $name = 'vendor'): RFQBid
    {
        $bidder = User::factory()->create(['role' => 'ROLE_VENDOR_OWNER', 'status' => 'ACTIVE']);

        return RFQBid::create([
            'rfq_id' => $rfq->id,
            'vendor_id' => $bidder->id,
            'bid_amount' => $amount,
            'proposal' => 'We propose a complete package covering setup, coverage and delivery.',
            'status' => 'PENDING',
        ]);
    }

    public function test_customer_can_reject_individual_pending_quote_without_closing_rfq(): void
    {
        $customer = $this->customer();
        $rfq = $this->makeRfq($customer);
        $rejected = $this->makeBid($rfq, 50000);
        $other = $this->makeBid($rfq, 45000);

        app(ServiceBookingService::class)->rejectQuote((int) $rejected->id, (int) $customer->id);

        $this->assertSame('REJECTED', $rejected->fresh()->status);
        $this->assertSame('PENDING', $other->fresh()->status);
        $this->assertSame('OPEN', $rfq->fresh()->status);

        // The other vendor can still be accepted.
        app(ServiceBookingService::class)->acceptQuote((int) $other->id, (int) $customer->id);
        $this->assertSame('ACCEPTED', $other->fresh()->status);
    }

    public function test_reject_quote_requires_rfq_ownership(): void
    {
        $customer = $this->customer();
        $rfq = $this->makeRfq($customer);
        $bid = $this->makeBid($rfq, 50000);

        try {
            app(ServiceBookingService::class)->rejectQuote((int) $bid->id, (int) $this->customer()->id);
            $this->fail('Non-owner should not be able to reject a quotation.');
        } catch (ServiceBookingException $e) {
            $this->assertNotSame('', $e->getMessage());
        }

        $this->assertSame('PENDING', $bid->fresh()->status);
    }

    public function test_answered_quote_cannot_be_rejected(): void
    {
        $customer = $this->customer();
        $rfq = $this->makeRfq($customer);
        $bid = $this->makeBid($rfq, 50000);

        app(ServiceBookingService::class)->acceptQuote((int) $bid->id, (int) $customer->id);

        $this->expectException(ServiceBookingException::class);
        app(ServiceBookingService::class)->rejectQuote((int) $bid->id, (int) $customer->id);
    }

    public function test_livewire_reject_quote_reports_feedback(): void
    {
        $customer = $this->customer();
        $rfq = $this->makeRfq($customer);
        $bid = $this->makeBid($rfq, 50000);

        Livewire::actingAs($customer)
            ->test(CustomerDashboard::class)
            ->call('rejectQuote', (int) $bid->id)
            ->assertOk();

        $this->assertSame('REJECTED', $bid->fresh()->status);
    }
}
