<?php

namespace Tests\Feature;

use App\Models\Hall;
use App\Support\PublicVenueLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PublicHallLocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_legacy_city_only_signup_does_not_claim_a_street_or_map_pin(): void
    {
        $hall = Hall::publicVisible()->firstOrFail();
        $hall->tenant->update(['country' => 'GB']);
        $hall->venue->update([
            'city' => 'Manchester',
            'area' => null,
            'address' => 'Manchester, United Kingdom',
            'latitude' => null,
            'longitude' => null,
            'google_maps_url' => 'https://www.google.com/maps?q=Manchester%2C+United+Kingdom&output=embed',
        ]);

        $page = $this->get(route('public.venue.details', $hall->slug))
            ->assertOk()
            ->assertSee('Manchester, United Kingdom')
            ->assertSee('Exact location not provided')
            ->assertDontSee('Open in Google Maps')
            ->assertDontSee('title="Venue map"', false)
            ->assertDontSee('Main Commercial Boulevard, Lahore');

        $address = $this->venueData($page)['address'];
        $this->assertSame('Manchester', $address['addressLocality']);
        $this->assertSame('GB', $address['addressCountry']);
        $this->assertArrayNotHasKey('streetAddress', $address);

        // Correct presentation without mutating legacy source data.
        $this->assertSame('Manchester, United Kingdom', $hall->venue->fresh()->address);
    }

    public function test_owner_location_and_safe_share_link_are_preserved_with_structured_address(): void
    {
        $hall = Hall::publicVisible()->firstOrFail();
        $hall->tenant->update(['country' => 'GB']);
        $hall->venue->update([
            'city' => 'Manchester',
            'area' => null,
            'address' => '24 Synthetic Orchard Road',
            'latitude' => '53.4800000',
            'longitude' => '-2.2400000',
            'google_maps_url' => 'https://maps.app.goo.gl/ExamplePin',
        ]);

        $page = $this->get(route('public.venue.details', $hall->slug))
            ->assertOk()
            ->assertSee('24 Synthetic Orchard Road, Manchester, United Kingdom')
            ->assertDontSee('Exact location not provided')
            ->assertSee('Open in Google Maps')
            ->assertSee('href="https://maps.app.goo.gl/ExamplePin"', false)
            ->assertSee('title="Venue map"', false)
            ->assertDontSee('src="https://maps.app.goo.gl/ExamplePin"', false);

        $address = $this->venueData($page)['address'];
        $this->assertSame('24 Synthetic Orchard Road', $address['streetAddress']);
        $this->assertSame('Manchester', $address['addressLocality']);
        $this->assertSame('GB', $address['addressCountry']);
    }

    public function test_unapproved_map_host_and_missing_country_do_not_become_public_defaults(): void
    {
        $hall = Hall::publicVisible()->firstOrFail();
        $hall->tenant->update(['country' => null]);
        $hall->venue->update([
            'city' => 'Karachi',
            'area' => 'Clifton',
            'address' => 'Clifton, Karachi, Pakistan',
            'latitude' => null,
            'longitude' => null,
            'google_maps_url' => 'https://www.google.com.evil.example/maps/place/private',
        ]);

        $page = $this->get(route('public.venue.details', $hall->slug))
            ->assertOk()
            ->assertSee('Clifton, Karachi')
            ->assertSee('Exact location not provided')
            ->assertDontSee('Open in Google Maps')
            ->assertDontSee('title="Venue map"', false)
            ->assertDontSee('google.com.evil.example');

        $address = $this->venueData($page)['address'];
        $this->assertSame('Karachi', $address['addressLocality']);
        $this->assertArrayNotHasKey('streetAddress', $address);
        $this->assertArrayNotHasKey('addressCountry', $address);
    }

    public function test_map_links_are_restricted_to_supported_https_locations(): void
    {
        foreach ([
            'javascript:alert(1)',
            'http://www.google.com/maps?q=Somewhere',
            'https://www.google.com.evil.example/maps/place/private',
            'https://www.google.com@evil.example/maps/place/private',
            'https://www.google.com/url?q=https://evil.example',
            'https://www.google.com/maps',
        ] as $url) {
            $this->assertNull(PublicVenueLocation::safeGoogleMapsUrl($url));
        }
        foreach ([
            'https://maps.app.goo.gl/ExamplePin',
            'https://www.google.com/maps/place/SyntheticVenue',
            'https://www.google.com/maps/embed?pb=synthetic',
            'https://maps.google.com/?q=Synthetic%20Venue',
        ] as $url) {
            $this->assertSame($url, PublicVenueLocation::safeGoogleMapsUrl($url));
        }
    }

    public function test_precise_coordinates_can_include_zero_and_default_zero_pair_is_not_a_location(): void
    {
        $hall = Hall::publicVisible()->firstOrFail();
        $venue = $hall->venue;
        $venue->fill([
            'address' => null,
            'google_maps_url' => null,
            'latitude' => '0',
            'longitude' => '37.125',
        ]);

        $location = PublicVenueLocation::details($venue, null);
        $this->assertSame(0.0, (float) $location['latitude']);
        $this->assertNotNull($location['map_url']);
        $this->assertNotNull($location['embed_url']);

        $venue->longitude = '0';
        $location = PublicVenueLocation::details($venue, null);
        $this->assertNull($location['latitude']);
        $this->assertNull($location['longitude']);
        $this->assertNull($location['map_url']);
        $this->assertNull($location['embed_url']);
    }

    private function venueData(TestResponse $response): array
    {
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $scripts);
        foreach ($scripts[1] as $json) {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (($data['@type'] ?? null) === 'EventVenue') {
                return $data;
            }
        }

        $this->fail('EventVenue JSON-LD was not rendered.');
    }
}
