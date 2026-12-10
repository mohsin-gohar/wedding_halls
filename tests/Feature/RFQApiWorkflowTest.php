<?php

namespace Tests\Feature;

use App\Models\RFQ;
use App\Models\RFQBid;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * End-to-end RFQ API lifecycle: create, invite, bid, revise, accept, reject,
 * award, cancel, authorization and single-award protection.
 */
class RFQApiWorkflowTest extends TestCase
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

    private function vendorTenant(string $categorySlug = 'catering'): array
    {
        $category = VendorCategory::query()->where('slug', $categorySlug)->firstOrFail();

        $tenant = Tenant::create([
            'name' => 'RFQ Vendor '.uniqid(),
            'slug' => 'rfq-vendor-'.uniqid(),
            'email' => 'rfq-vendor-'.uniqid().'@example.pk',
            'city' => 'Lahore',
            'currency' => 'PKR',
            'vendor_category_id' => $category->id,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
            'marketplace_visible' => true,
        ]);

        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        return [$tenant, $owner, $category];
    }

    public function test_complete_rfq_lifecycle_create_invite_bid_revise_accept_award(): void
    {
        $customer = $this->customer();
        [$tenant, $vendor, $category] = $this->vendorTenant();

        // Create
        $create = $this->actingAs($customer)->postJson('/api/v1/rfqs', [
            'title' => 'Walima catering for 300',
            'vendor_category_id' => $category->id,
            'tenant_id' => $tenant->id,
            'event_date' => now()->addDays(30)->toDateString(),
            'guest_count' => 300,
            'budget_min' => 100000,
            'budget_max' => 400000,
            'requirements' => 'Mughlai buffet.',
        ])->assertStatus(201);

        $rfqId = $create->json('rfq.id');
        $this->assertNotNull($rfqId);
        $this->assertDatabaseHas('rfqs', ['id' => $rfqId, 'client_id' => $customer->id, 'tenant_id' => $tenant->id, 'status' => 'OPEN']);
        $this->assertDatabaseHas('rfq_targets', ['rfq_id' => $rfqId, 'tenant_id' => $tenant->id]);

        // Invite (vendor user id maps to its tenant)
        $this->actingAs($customer)->postJson("/api/v1/rfqs/{$rfqId}/invite", ['vendor_ids' => [$vendor->id]])->assertOk();

        // Bid
        $bid = $this->actingAs($vendor)->postJson("/api/v1/rfqs/{$rfqId}/bids", [
            'bid_amount' => 250000,
            'proposal' => 'Full Mughlai buffet with service staff and decor.',
        ])->assertStatus(201)->json('bid');

        $this->assertSame('PENDING', $bid['status']);

        // Duplicate active bid is rejected
        $this->actingAs($vendor)->postJson("/api/v1/rfqs/{$rfqId}/bids", [
            'bid_amount' => 240000,
            'proposal' => 'Second bid should be rejected while one is active.',
        ])->assertStatus(409);

        // Revise
        $this->actingAs($vendor)->patchJson("/api/v1/rfq-bids/{$bid['id']}/revise", [
            'bid_amount' => 245000,
        ])->assertOk();
        $this->assertSame('245000.00', (string) RFQBid::query()->findOrFail($bid['id'])->bid_amount);

        // Accept
        $this->actingAs($customer)->postJson("/api/v1/rfq-bids/{$bid['id']}/accept")->assertOk();
        $this->assertSame('ACCEPTED', RFQBid::query()->findOrFail($bid['id'])->status);

        // Award
        $this->actingAs($customer)->postJson("/api/v1/rfq-bids/{$bid['id']}/award")->assertOk();

        $rfq = RFQ::query()->findOrFail($rfqId);
        $this->assertSame('AWARDED', $rfq->status);
        $this->assertSame((int) $bid['id'], (int) $rfq->awarded_bid_id);
        $this->assertSame('AWARDED', RFQBid::query()->findOrFail($bid['id'])->status);
    }

    public function test_second_award_is_impossible_and_rfq_cancel_rejects_bids(): void
    {
        $customer = $this->customer();
        [$tenant, $vendor, $category] = $this->vendorTenant();

        $rfqId = $this->actingAs($customer)->postJson('/api/v1/rfqs', [
            'title' => 'Mehndi decor',
            'vendor_category_id' => $category->id,
            'tenant_id' => $tenant->id,
        ])->assertStatus(201)->json('rfq.id');

        $first = $this->actingAs($vendor)->postJson("/api/v1/rfqs/{$rfqId}/bids", [
            'bid_amount' => 10000, 'proposal' => 'First detailed bid proposal.',
        ])->assertStatus(201)->json('bid');

        $second = $this->actingAs($vendor)->postJson("/api/v1/rfqs/{$rfqId}/bids", [
            'bid_amount' => 9000, 'proposal' => 'Second detailed bid proposal.',
        ]);

        // No second active bid; reject path covered on a fresh bid below.
        $this->assertSame(409, $second->status());

        $this->actingAs($customer)->postJson("/api/v1/rfq-bids/{$first['id']}/award")->assertOk();
        $this->actingAs($customer)->postJson("/api/v1/rfq-bids/{$first['id']}/award")->assertStatus(409);

        // Cancel a different open RFQ
        $rfq2 = $this->actingAs($customer)->postJson('/api/v1/rfqs', [
            'title' => 'Second request',
            'vendor_category_id' => $category->id,
            'tenant_id' => $tenant->id,
        ])->assertStatus(201)->json('rfq.id');

        $bid2 = $this->actingAs($vendor)->postJson("/api/v1/rfqs/{$rfq2}/bids", [
            'bid_amount' => 5000, 'proposal' => 'A valid pending bid proposal.',
        ])->assertStatus(201)->json('bid');

        $this->actingAs($customer)->postJson("/api/v1/rfqs/{$rfq2}/cancel")->assertOk();
        $this->assertSame('CANCELLED', RFQ::query()->findOrFail($rfq2)->status);
        $this->assertSame('REJECTED', RFQBid::query()->findOrFail($bid2['id'])->status);
    }

    public function test_ownership_and_tenant_isolation_are_enforced(): void
    {
        $customer = $this->customer();
        $otherCustomer = $this->customer();
        [$tenant, $vendor, $category] = $this->vendorTenant();
        [, $otherVendor] = $this->vendorTenant();

        $rfqId = $this->actingAs($customer)->postJson('/api/v1/rfqs', [
            'title' => 'Private request',
            'vendor_category_id' => $category->id,
            'tenant_id' => $tenant->id,
        ])->assertStatus(201)->json('rfq.id');

        // Another customer cannot view or cancel it.
        $this->actingAs($otherCustomer)->getJson("/api/v1/rfqs/{$rfqId}")->assertStatus(403);
        $this->actingAs($otherCustomer)->postJson("/api/v1/rfqs/{$rfqId}/cancel")->assertStatus(403);

        // A vendor that is not addressed or targeted cannot bid.
        $this->actingAs($otherVendor)->postJson("/api/v1/rfqs/{$rfqId}/bids", [
            'bid_amount' => 1000, 'proposal' => 'Unauthorized bid attempt here.',
        ])->assertStatus(409);

        // The addressed vendor can view and bid.
        $this->actingAs($vendor)->getJson("/api/v1/rfqs/{$rfqId}")->assertOk();
        $this->actingAs($vendor)->postJson("/api/v1/rfqs/{$rfqId}/bids", [
            'bid_amount' => 1000, 'proposal' => 'Authorized vendor bid proposal.',
        ])->assertStatus(201);
    }

    public function test_guest_is_unauthenticated_on_rfq_routes(): void
    {
        // No actingAs in this test: the request has no principal at all.
        $customer = $this->customer();
        [$tenant, , $category] = $this->vendorTenant();

        $rfq = RFQ::create([
            'client_id' => $customer->id,
            'tenant_id' => $tenant->id,
            'vendor_category_id' => $category->id,
            'title' => 'Guest probe request',
            'budget_range' => 'Not specified',
            'requirements' => 'Probe.',
            'status' => 'OPEN',
        ]);

        // Existing resource + no principal → authentication required, no data leak.
        $this->getJson("/api/v1/rfqs/{$rfq->id}")->assertStatus(401);
        $this->postJson('/api/v1/rfqs', [])->assertStatus(401);
    }
}
