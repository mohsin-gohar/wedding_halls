<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\VendorCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 9: sitemap and legal discoverability. Real pages only; no invented
 * city/category URLs.
 */
class SitemapAndLegalDiscoverabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_sitemap_lists_every_public_legal_page(): void
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        foreach ([
            'public.policies.terms',
            'public.policies.privacy',
            'public.policies.cancellation',
            'public.policies.vendor-agreement',
            'public.policies.commission-policy',
            'public.policies.subscription-terms',
            'public.policies.customer-booking-terms',
        ] as $route) {
            $this->assertStringContainsString(route($route), $xml, "Missing {$route} from sitemap.");
        }
    }

    public function test_sitemap_lists_city_and_city_category_pages_only_for_real_vendors(): void
    {
        $category = VendorCategory::query()->where('slug', 'catering')->firstOrFail();

        Tenant::create([
            'name' => 'Multan Catering House',
            'slug' => 'multan-catering-house',
            'email' => 'multan-catering@example.pk',
            'city' => 'Multan',
            'currency' => 'PKR',
            'vendor_category_id' => $category->id,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
            'marketplace_visible' => true,
        ]);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $this->assertStringContainsString(route('public.vendors.city', ['city' => 'multan']), $xml);
        $this->assertStringContainsString(route('public.vendors.city-category', ['city' => 'multan', 'category' => 'catering']), $xml);

        // A city with no visible vendors is never invented.
        $this->assertStringNotContainsString('/vendors/quetta', $xml);
    }

    public function test_public_vendor_and_city_lastmod_follow_record_updates(): void
    {
        $category = VendorCategory::query()->where('slug', 'catering')->firstOrFail();
        $this->travelTo(now()->addYear());
        $vendor = Tenant::create([
            'name' => 'Synthetic Sitemap Vendor',
            'slug' => 'synthetic-sitemap-vendor',
            'email' => 'synthetic-sitemap@example.test',
            'city' => 'Testville',
            'currency' => 'PKR',
            'vendor_category_id' => $category->id,
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addYear(),
            'is_active' => true,
            'marketplace_visible' => true,
        ]);
        $expected = $vendor->fresh()->updated_at->utc()->format('Y-m-d\TH:i:s\Z');
        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $lastMods = [];
        foreach ($xml->xpath('//s:url') as $entry) {
            $this->assertNotEmpty((string) $entry->lastmod, (string) $entry->loc);
            $lastMods[(string) $entry->loc] = (string) $entry->lastmod;
        }
        $this->assertSame($expected, $lastMods[route('public.vendor-profile', $vendor->slug)]);
        $this->assertSame($expected, $lastMods[route('public.vendors.city', ['city' => 'testville'])]);
        $this->assertSame($expected, $lastMods[route('public.vendors.city-category', ['city' => 'testville', 'category' => 'catering'])]);
        $this->travelBack();
    }

    public function test_global_footer_links_every_legal_document(): void
    {
        $response = $this->get('/')->assertOk();

        foreach ([
            'public.policies.terms',
            'public.policies.privacy',
            'public.policies.cancellation',
            'public.policies.vendor-agreement',
            'public.policies.commission-policy',
            'public.policies.subscription-terms',
            'public.policies.customer-booking-terms',
        ] as $route) {
            $response->assertSee(route($route), false);
        }
    }
}
