<?php

namespace Tests\Feature;

use App\Livewire\PublicVenues;
use App\Models\Hall;
use App\Models\Tenant;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class PublicVenuePresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_uses_feature_copy_and_respects_the_kitchen_flag(): void
    {
        config(['platform.kitchen_module_enabled' => false]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Explore wedding venues')
            ->assertSee('Find the right guest capacity')
            ->assertSee('Check dates and shifts')
            ->assertSee('Editorial images for inspiration, not photos of listed halls.')
            ->assertDontSee('Celebrations Hosted')
            ->assertDontSee('99.4%')
            ->assertDontSee('Zero Double-Bookings')
            ->assertDontSee('Kitchen order slips');

        config(['platform.kitchen_module_enabled' => true]);

        $this->get('/')->assertOk()->assertSee('Kitchen order slips');
    }

    public function test_missing_photos_use_a_local_placeholder_on_the_homepage_and_directory_cards(): void
    {
        $tenant = Tenant::create([
            'name' => 'Approved Listing Group',
            'slug' => 'approved-listing',
            'email' => 'approved@example.test',
            'city' => 'Lahore',
            'verification_status' => 'APPROVED',
            'is_active' => true,
            'marketplace_visible' => true,
        ]);
        $venue = Venue::create([
            'tenant_id' => $tenant->id,
            'name' => 'Approved Complex',
            'slug' => 'approved-complex',
            'city' => 'Lahore',
            'is_active' => true,
        ]);

        $attributes = [
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'min_capacity' => 100,
            'max_capacity' => 500,
            'base_rent' => 100000,
            'is_active' => true,
            'is_featured' => true,
            'listing_status' => 'LISTED',
        ];
        Hall::create($attributes + ['name' => 'Hall Awaiting Photos']);
        Hall::create($attributes + [
            'name' => 'Hall With A Supplier Photo',
            'cover_image' => '/fixtures/supplier-hall-photo.jpg',
        ]);

        Cache::forget('home.featured.v3');

        foreach (['/', '/venues'] as $path) {
            $page = $this->get($path)
                ->assertOk()
                ->assertSee('Hall Awaiting Photos')
                ->assertSee('Photos coming soon')
                ->assertDontSee('alt="Hall Awaiting Photos"', false)
                ->assertSee('alt="Hall With A Supplier Photo"', false)
                ->assertSee('src="/fixtures/supplier-hall-photo.jpg"', false);

            $this->assertMatchesRegularExpression(
                '/<img[^>]+\/images\/riwaj-grand-mark\.svg[^>]+>\s*<span[^>]+>Photos coming soon<\/span>/',
                $page->getContent()
            );
        }
    }

    public function test_calendar_hides_booking_actions_when_venue_filters_match_no_halls(): void
    {
        Livewire::test(PublicVenues::class)
            ->assertSee('Availability will appear when verified halls are listed.')
            ->assertDontSeeHtml('wire:click="triggerBooking(');

        $tenant = Tenant::create([
            'name' => 'Calendar Listing Group',
            'slug' => 'calendar-listing',
            'email' => 'calendar-listing@example.test',
            'city' => 'Lahore',
            'verification_status' => 'APPROVED',
            'is_active' => true,
            'marketplace_visible' => true,
        ]);
        $venue = Venue::create([
            'tenant_id' => $tenant->id,
            'name' => 'Calendar Complex',
            'slug' => 'calendar-complex',
            'city' => 'Lahore',
            'is_active' => true,
        ]);
        $hall = Hall::create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'name' => 'Calendar Ballroom',
            'min_capacity' => 100,
            'max_capacity' => 500,
            'base_rent' => 100000,
            'is_active' => true,
            'listing_status' => Hall::LISTING_STATUS_LISTED,
        ]);

        Livewire::test(PublicVenues::class)
            ->assertSee('Calendar Ballroom')
            ->assertSet('calendarHallId', $hall->id)
            ->assertSeeHtml('wire:click="triggerBooking(')
            ->set('guests', '600')
            ->assertSee('No matching halls to show on the availability calendar.')
            ->assertDontSeeHtml('wire:click="triggerBooking(')
            ->assertSet('calendarHallId', null)
            ->call('triggerBooking', 'EVENING', false)
            ->assertNotDispatched('openWalkInModal')
            ->call('resetFilters')
            ->assertSet('calendarHallId', $hall->id)
            ->assertSeeHtml('wire:click="triggerBooking(');
    }

    public function test_public_venue_pages_show_consistent_quote_specific_payment_terms(): void
    {
        foreach (['/faqs', '/venues'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('Deposit amounts and payment dates vary by venue and booking.')
                ->assertSee('written quote or reservation terms')
                ->assertDontSee('PKR 50,000 to PKR 200,000')
                ->assertDontSee('50% token advance')
                ->assertDontSee('WhatsApp notifications are issued automatically');
        }
    }
}
