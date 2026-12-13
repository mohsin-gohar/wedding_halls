<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\VendorCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class VendorCompareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function vendor(string $name, bool $visible = true, ?string $city = 'Lahore'): Tenant
    {
        $category = VendorCategory::query()->where('slug', 'photography')->firstOrFail();

        return Tenant::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.uniqid(),
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid().'@example.pk',
            'phone' => '+92 300 1112233',
            'city' => $city,
            'currency' => 'PKR',
            'vendor_category_id' => $category->id,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
            'marketplace_visible' => $visible,
            'rating_avg' => 4.5,
            'rating_count' => 8,
        ]);
    }

    public function test_compares_requested_visible_vendors_in_order(): void
    {
        $a = $this->vendor('Alpha Studios');
        $b = $this->vendor('Beta Frames');

        $this->get(route('public.vendors.compare', ['ids' => $a->id.','.$b->id]))
            ->assertOk()
            ->assertSeeInOrder(['Alpha Studios', 'Beta Frames'])
            ->assertSee('Photography & Videography')
            ->assertSee('4.5')
            ->assertDontSee($a->email)
            ->assertDontSee($b->email);
    }

    public function test_hidden_vendor_is_never_compared(): void
    {
        $visible = $this->vendor('Visible Vendor');
        $hidden = $this->vendor('Hidden Vendor', false);

        $this->get(route('public.vendors.compare', ['ids' => $visible->id.','.$hidden->id]))
            ->assertOk()
            ->assertSee('Visible Vendor')
            ->assertDontSee('Hidden Vendor');
    }

    public function test_comparison_is_bounded_to_four_and_ignores_invalid_ids(): void
    {
        $vendors = collect(range(1, 5))->map(fn ($i) => $this->vendor('Compare Vendor '.$i));

        $ids = $vendors->pluck('id')->implode(',');
        $response = $this->get(route('public.vendors.compare', ['ids' => $ids]))->assertOk();

        foreach ($vendors->take(4) as $vendor) {
            $response->assertSee($vendor->name);
        }
        $response->assertDontSee($vendors[4]->name);

        $this->get(route('public.vendors.compare', ['ids' => 'not-a-uuid,also-bad']))
            ->assertOk()
            ->assertSee('No vendors selected');
    }

    public function test_empty_comparison_shows_honest_empty_state(): void
    {
        $this->get(route('public.vendors.compare'))
            ->assertOk()
            ->assertSee('No vendors selected')
            ->assertSee('Browse the Marketplace');
    }
}
