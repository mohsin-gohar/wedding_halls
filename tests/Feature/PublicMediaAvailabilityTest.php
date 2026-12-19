<?php

namespace Tests\Feature;

use App\Livewire\PublicGallery;
use App\Livewire\PublicHallDetails;
use App\Models\Hall;
use App\Models\Tenant;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PublicMediaAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_listing_without_its_own_media_uses_a_brand_placeholder_not_stock(): void
    {
        $hall = $this->hall();
        $this->get(route('public.venue.details', $hall->slug))
            ->assertOk()
            ->assertSee('Photos coming soon')
            ->assertSee('No optional services have been published')
            ->assertDontSee('images.unsplash.com')
            ->assertDontSee('VIP Bridal Luxury Dressing Suite');

        $this->get('/marketplace')->assertOk()
            ->assertSee('Photos coming soon')
            ->assertDontSee('images.unsplash.com');

        $this->get('/gallery')->assertOk()
            ->assertSee('No venue photos have been published yet.')
            ->assertSee('No video tours have been published yet.')
            ->assertDontSee('images.unsplash.com');
    }

    public function test_published_hall_media_can_be_selected_and_appears_in_photo_gallery(): void
    {
        $hall = $this->hall([
            'cover_image' => '/images/published-cover.png',
            'images' => ['/images/published-cover.png', '/images/published-photo-2.png'],
        ]);

        Livewire::test(PublicHallDetails::class, ['slug' => $hall->slug])
            ->assertSet('activePhoto', '/images/published-cover.png')
            ->call('setPhoto', '/images/published-photo-2.png')
            ->assertSet('activePhoto', '/images/published-photo-2.png')
            ->call('setPhoto', '/images/unrelated.png')
            ->assertSet('activePhoto', '/images/published-photo-2.png');

        Livewire::test(PublicGallery::class)
            ->call('setCategory', 'PHOTOS')
            ->assertSee($hall->name)
            ->assertSee('published-cover.png')
            ->assertDontSee('Venue Video Tours');
    }

    private function hall(array $media = []): Hall
    {
        $tenant = Tenant::create([
            'name' => 'Hall with published media',
            'slug' => 'media-fixture',
            'city' => 'Lahore',
            'email' => 'fixture@example.test',
            'verification_status' => 'APPROVED',
            'is_active' => true,
            'marketplace_visible' => true,
        ]);

        $venue = Venue::create([
            'tenant_id' => $tenant->id,
            'name' => 'Media Fixture Venue',
            'slug' => 'media-fixture-venue',
            'city' => 'Lahore',
            'is_active' => true,
        ]);

        return Hall::create($media + [
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'name' => 'Media Fixture Hall',
            'min_capacity' => 100,
            'max_capacity' => 500,
            'base_rent' => 100000,
            'is_active' => true,
            'listing_status' => 'LISTED',
        ]);
    }
}
