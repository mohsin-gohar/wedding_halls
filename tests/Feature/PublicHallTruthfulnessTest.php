<?php

namespace Tests\Feature;

use App\Livewire\PublicHallDetails;
use App\Models\Hall;
use App\Models\Tenant;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PublicHallTruthfulnessTest extends TestCase
{
    use RefreshDatabase;

    private function hall(array $tenantFields = [], array $venueFields = [], array $hallFields = []): Hall
    {
        $tenant = Tenant::create(array_merge([
            'name' => 'Synthetic Venue Operator',
            'slug' => 'synthetic-operator',
            'is_active' => true,
            'verification_status' => 'APPROVED',
            'currency' => 'PKR',
        ], $tenantFields));

        $venue = Venue::create(array_merge([
            'tenant_id' => $tenant->id,
            'name' => 'Synthetic Venue',
            'slug' => 'synthetic-venue',
            'city' => '',
        ], $venueFields));

        return Hall::create(array_merge([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'name' => 'Synthetic Hall',
            'slug' => 'synthetic-hall',
            'is_active' => true,
            'min_capacity' => 100,
            'max_capacity' => 400,
            'base_rent' => 10000,
            'services' => [],
            'images' => [],
            'videos' => [],
            'website_settings' => [],
            'has_air_conditioning' => false,
            'has_generator_backup' => false,
            'has_bridal_room' => false,
        ], $hallFields));
    }

    public function test_empty_venue_does_not_invent_services_photos_reviews_or_booking_terms(): void
    {
        $hall = $this->hall();

        $response = $this->get(route('hall.showcase', $hall->slug));
        $response->assertOk()
            ->assertSee('No venue description has been provided.')
            ->assertSee('No venue services have been published.')
            ->assertSee('No venue reviews have been published.')
            ->assertSee('No venue photos published.')
            ->assertSee('Map unavailable')
            ->assertSee('Contact the venue for operating hours.')
            ->assertSee('Contact the venue for its booking and payment rules.')
            ->assertDontSee('500 kVA Caterpillar')
            ->assertDontSee('VIP Bridal Luxury Dressing Suite')
            ->assertDontSee('Chaudhry Bilal')
            ->assertDontSee('Verified Host')
            ->assertDontSee('50% Token advance')
            ->assertDontSee('Main Commercial Boulevard, Lahore')
            ->assertSee('"priceRange":"PKR 10,000.00"', false);

        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $matches);
        $venueSchema = collect($matches[1])
            ->map(fn ($json) => json_decode($json, true))
            ->first(fn ($schema) => ($schema['@type'] ?? null) === 'EventVenue');
        $this->assertNotNull($venueSchema);
        $this->assertArrayNotHasKey('address', $venueSchema);
        $this->assertArrayNotHasKey('image', $venueSchema);
        $this->assertSame([], $hall->fresh()->services);
    }

    public function test_configured_currency_location_and_catalog_are_rendered_without_conversion(): void
    {
        $hall = $this->hall(
            ['country' => 'AE', 'currency' => 'AED'],
            ['city' => 'Dubai', 'address' => 'Synthetic Street'],
            [
                'description' => 'Venue-entered description.',
                'base_rent' => 12500.75,
                'services' => [
                    ['title' => 'Configured service', 'description' => 'Venue-entered service.', 'price' => 120.50, 'is_complimentary' => false],
                ],
                'cover_image' => 'https://example.test/cover.jpg',
                'images' => ['https://example.test/photo.jpg'],
                'website_settings' => ['reviews' => [
                    ['rating' => 4, 'author' => 'Synthetic Reviewer', 'event' => 'Test event', 'quote' => 'Venue-entered review.'],
                ]],
            ],
        );

        $this->get(route('hall.showcase', $hall->slug))->assertOk()
            ->assertSee('Configured service')
            ->assertSee('AED 120.50')
            ->assertSee('AED 12,500.75')
            ->assertSee('"priceRange":"AED 12,500.75"', false)
            ->assertSee('"addressCountry":"AE"', false)
            ->assertSee('"addressLocality":"Dubai"', false)
            ->assertSee('Venue-entered description.')
            ->assertSee('Synthetic Street')
            ->assertSee('Venue-entered review.')
            ->assertSee('Venue-provided')
            ->assertDontSee('Verified Host')
            ->assertDontSee('500 kVA Caterpillar');

        Livewire::test(PublicHallDetails::class, ['slug' => $hall->slug])
            ->assertSet('activePhoto', 'https://example.test/cover.jpg')
            ->call('setPhoto', 'https://example.test/photo.jpg')
            ->assertSet('activePhoto', 'https://example.test/photo.jpg')
            ->call('setPhoto', 'https://example.test/not-configured.jpg')
            ->assertSet('activePhoto', 'https://example.test/photo.jpg');
    }
}
