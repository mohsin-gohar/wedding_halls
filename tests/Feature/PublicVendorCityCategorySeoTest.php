<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\VendorCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicVendorCityCategorySeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_city_and_city_category_pages_render_real_data_and_json_ld(): void
    {
        $category = VendorCategory::query()->where('slug', 'catering')->firstOrFail();

        Tenant::create([
            'name' => 'Lahore Catering Co',
            'slug' => 'lahore-catering-co',
            'email' => 'lahore-catering@example.pk',
            'city' => 'Lahore',
            'phone' => '+92 300 1112233',
            'currency' => 'PKR',
            'vendor_category_id' => $category->id,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
            'marketplace_visible' => true,
        ]);

        $cityResponse = $this->get(route('public.vendors.city', ['city' => 'lahore']))->assertOk();
        $cityResponse->assertSee('Lahore Wedding & Event Vendors');
        $cityResponse->assertSee('Lahore Catering Co');
        $cityResponse->assertSee('BreadcrumbList');
        $cityResponse->assertSee('LocalBusiness');
        $cityResponse->assertSee('addressLocality');
        $cityResponse->assertSee('Lahore');
        $cityResponse->assertDontSee('Karachi Catering Fabricated');

        $categoryResponse = $this->get(route('public.vendors.city-category', ['city' => 'lahore', 'category' => 'catering']))->assertOk();
        $categoryResponse->assertSee('Catering & Food in Lahore');
        $categoryResponse->assertSee('Lahore Catering Co');
        $categoryResponse->assertSee('BreadcrumbList');
        $categoryResponse->assertSee('LocalBusiness');
    }

    public function test_unknown_city_renders_honest_empty_state_without_fabrication(): void
    {
        $response = $this->get(route('public.vendors.city', ['city' => 'atlantis-nope']))->assertOk();
        $response->assertSee('No listed vendors match right now.');
        $response->assertSee('Nothing is fabricated');
    }
}
