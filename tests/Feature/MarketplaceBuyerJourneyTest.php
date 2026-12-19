<?php

namespace Tests\Feature;

use App\Livewire\PublicVendors;
use App\Livewire\VendorQuoteRequest;
use App\Models\RFQ;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Models\VendorPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class MarketplaceBuyerJourneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_compare_selection_is_public_bounded_and_survives_the_link_back(): void
    {
        $a = $this->vendor('Alpha Studios');
        $b = $this->vendor('Beta Frames');
        $hidden = $this->vendor('Hidden Supply');
        $hidden->update(['marketplace_visible' => false]);

        Livewire::test(PublicVendors::class)
            ->call('toggleComparison', $hidden->id)->assertSet('compare', '')
            ->call('toggleComparison', $a->id)->assertSet('compare', $a->id)
            ->assertSee('Select one more vendor')
            ->call('toggleComparison', $b->id)->assertSet('compare', $a->id.','.$b->id)
            ->assertSee('Compare selected')
            ->call('toggleComparison', $a->id)->assertSet('compare', $b->id)
            ->call('clearComparison')->assertSet('compare', '');

        $this->get(route('public.vendors.compare', ['ids' => $a->id.','.$b->id]))
            ->assertOk()
            ->assertSeeInOrder([$a->name, $b->name])
            ->assertSee(route('public.vendors', ['compare' => $a->id.','.$b->id]), false);

        $extra = collect(['C', 'D', 'E'])->map(fn ($name) => $this->vendor('Vendor '.$name));
        $selected = collect([$a, $b])->concat($extra->take(2))->pluck('id')->implode(',');

        Livewire::test(PublicVendors::class)
            ->set('compare', $selected)
            ->call('toggleComparison', $extra->last()->id)
            ->assertSet('compare', $selected);
    }

    public function test_clear_all_resets_available_date_verification_and_sort(): void
    {
        Livewire::test(PublicVendors::class)
            ->set('verified', '1')
            ->set('availableOn', now()->addWeek()->toDateString())
            ->set('sort', 'newest')
            ->assertSee('Clear all')
            ->call('resetFilters')
            ->assertSet('verified', '')
            ->assertSet('availableOn', '')
            ->assertSet('sort', 'featured');
    }

    public function test_profile_and_direct_booking_keep_a_valid_package_in_the_quote(): void
    {
        $vendor = $this->vendor('Decor Studio');
        $package = $this->package($vendor, 'Bespoke Stage Package');
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER']);
        $params = ['slug' => $vendor->slug, 'package' => $package->id];

        $this->get(route('public.vendor-profile', $vendor->slug))->assertOk()
            ->assertSee(route('public.vendor-quote', $params), false);

        $this->actingAs($customer)->get(route('public.vendor-book', $params))
            ->assertOk()->assertSee('Price on request')->assertSee(route('public.vendor-quote', $params), false);

        $this->get(route('public.vendor-quote', $params))
            ->assertOk()->assertSee($package->name);

        Livewire::withQueryParams(['package' => $package->id])
            ->test(VendorQuoteRequest::class, ['slug' => $vendor->slug])
            ->set('eventName', 'Wedding stage')
            ->set('eventDate', now()->addDays(14)->toDateString())
            ->call('save')->assertHasNoErrors()->assertSet('submitted', true);
        $rfq = RFQ::query()->where('client_id', $customer->id)->sole();
        $this->assertSame($package->id, $rfq->preferences['package_id']);
        $this->assertSame($package->name, $rfq->preferences['package_name']);

        $owner = User::factory()->create(['role' => 'ROLE_TENANT_OWNER', 'tenant_id' => $vendor->id]);
        $this->actingAs($owner)->get(route('vendor.quotes'))
            ->assertOk()->assertSee('Requested item:')->assertSee($package->name);
    }

    public function test_a_package_belonging_to_another_vendor_is_not_attached(): void
    {
        $vendor = $this->vendor('Chosen Studio');
        $other = $this->vendor('Other Studio');
        $foreign = $this->package($other, 'Another Vendor Package');
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER']);

        Livewire::actingAs($customer)->test(VendorQuoteRequest::class, ['slug' => $vendor->slug])
            ->set('package', $foreign->id)
            ->assertDontSee($foreign->name)
            ->set('eventName', 'Wedding stage')
            ->set('eventDate', now()->addDays(14)->toDateString())
            ->call('save')->assertHasNoErrors()->assertSet('submitted', true);

        $rfq = RFQ::query()->where('client_id', $customer->id)->sole();
        $this->assertNull($rfq->preferences['package_id']);
        $this->assertNull($rfq->preferences['package_name']);
    }

    private function vendor(string $name): Tenant
    {
        $category = VendorCategory::firstOrCreate(
            ['slug' => 'decoration'],
            ['name' => 'Decoration', 'booking_mode' => 'DATE_EVENT', 'is_active' => true],
        );

        return Tenant::create([
            'name' => $name,
            'slug' => Str::slug($name),
            'email' => Str::slug($name).'@example.test',
            'city' => 'Lahore',
            'vendor_category_id' => $category->id,
            'verification_status' => 'APPROVED',
            'is_active' => true,
            'marketplace_visible' => true,
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
        ]);
    }

    private function package(Tenant $vendor, string $name): VendorPackage
    {
        return VendorPackage::create([
            'tenant_id' => $vendor->id,
            'vendor_category_id' => $vendor->vendor_category_id,
            'name' => $name,
            'pricing_type' => 'QUOTE_ONLY',
            'is_active' => true,
        ]);
    }
}
