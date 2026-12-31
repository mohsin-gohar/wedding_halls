<?php

namespace Tests\Feature;

use App\Livewire\PublicHallDetails;
use App\Models\Hall;
use App\Models\ListingInquiry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorLocation;
use App\Models\Venue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class ListingInquiryInboxTest extends TestCase
{
    use RefreshDatabase;

    private function hall(string $slug): Hall
    {
        $tenant = Tenant::create([
            'name' => $slug,
            'slug' => $slug,
            'email' => $slug.'@example.test',
            'city' => 'Lahore',
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'is_active' => true,
            'marketplace_visible' => true,
        ]);
        $venue = Venue::create([
            'tenant_id' => $tenant->id,
            'name' => $slug,
            'slug' => $slug,
            'city' => 'Lahore',
            'address' => 'Synthetic test venue',
            'is_active' => true,
        ]);

        return Hall::create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'name' => $slug,
            'slug' => $slug,
            'min_capacity' => 10,
            'max_capacity' => 100,
            'base_rent' => 1000,
            'is_active' => true,
            'listing_status' => Hall::LISTING_STATUS_LISTED,
        ]);
    }

    private function user(Hall $hall, string $role): User
    {
        return User::create([
            'tenant_id' => $hall->tenant_id,
            'name' => 'Test operator',
            'email' => $role.$hall->slug.'@example.test',
            'password' => Hash::make('test-password'),
            'role' => $role,
            'status' => 'ACTIVE',
        ]);
    }

    public function test_guest_hall_inquiry_is_saved_and_visible_only_to_authorized_tenant(): void
    {
        $this->withoutVite();
        $hall = $this->hall('hall-one');
        $other = $this->hall('hall-two');

        Livewire::test(PublicHallDetails::class, ['slug' => $hall->slug])
            ->set('inquiryName', 'Synthetic Customer')
            ->set('inquiryPhone', '03001234567')
            ->set('inquiryEmail', 'customer@example.test')
            ->set('inquiryMessage', 'Synthetic wedding details only.')
            ->call('submitInquiry')
            ->assertHasNoErrors()
            ->assertSet('inquiryFeedback', 'Your inquiry has been saved for venue staff to review. This is not a confirmed booking.');

        $this->assertDatabaseHas('listing_inquiries', [
            'tenant_id' => $hall->tenant_id,
            'hall_id' => $hall->id,
            'message' => 'Synthetic wedding details only.',
        ]);
        ListingInquiry::create([
            'tenant_id' => $other->tenant_id,
            'hall_id' => $other->id,
            'name' => 'Other customer',
            'phone' => '03000000000',
            'message' => 'Private other tenant inquiry',
            'purpose' => 'BOOKING',
            'status' => 'NEW',
        ]);

        $this->get(route('vendor.listing-inquiries'))->assertRedirect(route('login'));
        $this->actingAs($this->user($hall, 'ROLE_TENANT_OWNER'))
            ->get(route('vendor.listing-inquiries', ['hall' => $hall->id]))
            ->assertOk()
            ->assertSee('Synthetic wedding details only.')
            ->assertSee('customer@example.test')
            ->assertDontSee('Private other tenant inquiry');
        $this->get(route('vendor.listing-inquiries', ['hall' => $other->id]))->assertNotFound();
        $this->actingAs($this->user($hall, 'ROLE_ACCOUNTANT'))
            ->get(route('vendor.listing-inquiries'))->assertForbidden();
        $manager = $this->user($hall, 'ROLE_MANAGER');
        $this->actingAs($manager)
            ->get(route('vendor.listing-inquiries', ['hall' => $hall->id]))
            ->assertOk()
            ->assertSee('Synthetic wedding details only.')
            ->assertDontSee('Private other tenant inquiry');
        $branch = VendorLocation::create([
            'tenant_id' => $hall->tenant_id,
            'name' => 'Synthetic branch',
            'slug' => 'synthetic-branch',
            'city' => 'Lahore',
            'address' => 'Synthetic address',
        ]);
        $manager->update(['vendor_location_id' => $branch->id]);
        $this->actingAs($manager->fresh())
            ->get(route('vendor.listing-inquiries'))
            ->assertForbidden();
    }
}
