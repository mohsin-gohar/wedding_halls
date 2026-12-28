<?php

namespace Tests\Feature;

use App\Livewire\AdminDashboard;
use App\Models\Hall;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VenueAdminBrandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_public_pages_use_current_venue_admin_branding(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Private Venue Admin Operations Workspace')
            ->assertDontSee('Rent Admin');

        $this->get(route('public.about'))
            ->assertOk()
            ->assertSee('Venue Admin dashboard')
            ->assertDontSee('Rent Admin');

        $this->get(route('public.services'))
            ->assertOk()
            ->assertSee('Private Venue Admin Dashboard')
            ->assertDontSee('Rent Admin');

        $hall = Hall::query()->firstOrFail();
        $this->get(route('hall.showcase', $hall->slug))
            ->assertOk()
            ->assertDontSee('Rent Admin');
    }

    public function test_owner_dashboard_and_media_title_use_current_branding(): void
    {
        $owner = User::query()->where('role', 'ROLE_TENANT_OWNER')->firstOrFail();
        $this->actingAs($owner);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('RENT ADMIN');

        $this->get(route('hall.media'))
            ->assertOk()
            ->assertSee('Hall Website &amp; Brand Manager — Riwaj Grand', false)
            ->assertSee('Venue Admin Suite')
            ->assertDontSee('Rent Admin');
    }

    public function test_platform_provisioning_form_uses_current_venue_admin_labels(): void
    {
        $admin = User::query()->where('role', 'ROLE_SUPER_ADMIN')->firstOrFail();

        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('openProvisionModal')
            ->assertSee('Venue Admin Login Credentials')
            ->assertSee('Venue Admin Full Name')
            ->assertDontSee('Rent Admin');
    }
}
