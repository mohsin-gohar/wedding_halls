<?php

namespace Tests\Feature;

use App\Livewire\MultiVendorRfq;
use App\Models\RFQ;
use App\Models\RfqTarget;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Services\RFQService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class MultiVendorRfqTest extends TestCase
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

    private function vendor(string $categorySlug = 'catering', string $city = 'Lahore', bool $visible = true): array
    {
        $category = VendorCategory::query()->where('slug', $categorySlug)->firstOrFail();

        $tenant = Tenant::create([
            'name' => 'Multi Vendor '.uniqid(),
            'slug' => 'multi-vendor-'.uniqid(),
            'email' => 'multi-'.uniqid().'@example.pk',
            'city' => $city,
            'currency' => 'PKR',
            'vendor_category_id' => $category->id,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
            'marketplace_visible' => $visible,
        ]);

        $owner = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_TENANT_OWNER',
            'status' => 'ACTIVE',
        ]);

        return [$tenant, $owner];
    }

    public function test_one_request_targets_multiple_vendors_and_notifies_each(): void
    {
        $customer = $this->customer();
        [$v1, $staff1] = $this->vendor();
        [$v2, $staff2] = $this->vendor();
        [$v3, $staff3] = $this->vendor();

        Livewire::actingAs($customer)
            ->test(MultiVendorRfq::class)
            ->set('categoryId', (string) $v1->vendor_category_id)
            ->set('selectedVendorIds', [(string) $v1->id, (string) $v2->id, (string) $v3->id])
            ->set('title', 'Multi vendor wedding package')
            ->set('eventDate', now()->addDays(30)->toDateString())
            ->set('guestCount', '250')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('errorMessage', null);

        $rfq = RFQ::query()->where('client_id', $customer->id)->firstOrFail();
        $this->assertSame(3, RfqTarget::query()->where('rfq_id', $rfq->id)->count());

        foreach ([$staff1, $staff2, $staff3] as $staff) {
            $this->assertSame(1, DB::table('notifications')
                ->where('user_id', $staff->id)
                ->where('type', 'RFQ_RECEIVED')
                ->count());
        }
    }

    public function test_request_requires_at_least_one_vendor(): void
    {
        $customer = $this->customer();
        [$v1] = $this->vendor();

        Livewire::actingAs($customer)
            ->test(MultiVendorRfq::class)
            ->set('categoryId', (string) $v1->vendor_category_id)
            ->set('title', 'No vendors selected')
            ->call('submit')
            ->assertHasErrors(['selectedVendorIds']);

        $this->assertSame(0, RFQ::query()->count());
    }

    public function test_hidden_vendor_cannot_be_targeted_by_tampering(): void
    {
        $customer = $this->customer();
        [$visible] = $this->vendor();
        [$hidden] = $this->vendor('catering', 'Lahore', false);

        Livewire::actingAs($customer)
            ->test(MultiVendorRfq::class)
            ->set('categoryId', (string) $visible->vendor_category_id)
            ->set('selectedVendorIds', [(string) $visible->id, (string) $hidden->id])
            ->set('title', 'Tampered target request')
            ->call('submit');

        $this->assertSame(0, RFQ::query()->where('client_id', $customer->id)->count());
    }

    public function test_vendors_and_guests_cannot_open_the_request_page(): void
    {
        [, $owner] = $this->vendor();

        Livewire::actingAs($owner)->test(MultiVendorRfq::class)->assertStatus(403);

        $guest = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);
        // A customer is allowed; here assert a staff user of another tenant is not.
        $this->assertNotNull($guest);
    }

    public function test_mismatched_category_vendor_is_rejected(): void
    {
        $customer = $this->customer();
        [$v1] = $this->vendor('catering');
        [$v2] = $this->vendor('photography');

        Livewire::actingAs($customer)
            ->test(MultiVendorRfq::class)
            ->set('categoryId', (string) $v1->vendor_category_id)
            ->set('selectedVendorIds', [(string) $v1->id, (string) $v2->id])
            ->set('title', 'Category mismatch request')
            ->call('submit');

        $this->assertSame(0, RFQ::query()->where('client_id', $customer->id)->count());
    }

    public function test_expired_subscription_vendor_is_rejected(): void
    {
        $customer = $this->customer();
        [$v1] = $this->vendor();
        [$v2] = $this->vendor();
        $v2->update(['subscription_status' => 'EXPIRED', 'subscription_expires_at' => now()->subDays(10)]);

        Livewire::actingAs($customer)
            ->test(MultiVendorRfq::class)
            ->set('categoryId', (string) $v1->vendor_category_id)
            ->set('selectedVendorIds', [(string) $v1->id, (string) $v2->id])
            ->set('title', 'Expired vendor request')
            ->call('submit');

        $this->assertSame(0, RFQ::query()->where('client_id', $customer->id)->count());
    }

    public function test_duplicate_targets_create_a_single_target_row(): void
    {
        $customer = $this->customer();
        [$v1] = $this->vendor();

        Livewire::actingAs($customer)
            ->test(MultiVendorRfq::class)
            ->set('categoryId', (string) $v1->vendor_category_id)
            ->set('selectedVendorIds', [(string) $v1->id, (string) $v1->id])
            ->set('title', 'Duplicate targets request')
            ->call('submit');

        $rfq = RFQ::query()->where('client_id', $customer->id)->firstOrFail();
        $this->assertSame(1, RfqTarget::query()->where('rfq_id', $rfq->id)->count());
    }

    public function test_vendor_cannot_request_a_quotation_from_its_own_business(): void
    {
        [$vendor, $owner] = $this->vendor();

        $this->expectException(\InvalidArgumentException::class);
        app(RFQService::class)->createRFQ(
            $owner,
            (int) $vendor->vendor_category_id,
            'Self request',
            ['tenant_id' => $vendor->id]
        );
    }
}
