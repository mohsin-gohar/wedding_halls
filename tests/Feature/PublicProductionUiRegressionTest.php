<?php

namespace Tests\Feature;

use App\Livewire\PublicChatWidget;
use App\Livewire\PublicVenues;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PublicProductionUiRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_fields_have_explicit_labels_and_required_attributes(): void
    {
        $page = $this->get(route('public.contact'))->assertOk();

        foreach (['name', 'email', 'phone', 'city', 'eventDate', 'message'] as $field) {
            $page->assertSee('for="contact-'.$field.'"', false)
                ->assertSee('id="contact-'.$field.'"', false);
        }

        foreach (['name', 'email', 'phone', 'city', 'message'] as $field) {
            $page->assertSee('wire:model="'.$field.'" required', false);
        }
    }

    public function test_empty_marketplace_keeps_supported_city_visible_and_resets(): void
    {
        Livewire::withQueryParams(['city' => 'Lahore'])
            ->test(PublicVenues::class)
            ->assertSet('city', 'Lahore')
            ->assertSeeHtml('<option value="Lahore" selected')
            ->call('resetFilters')
            ->assertSet('city', 'All');
    }

    public function test_generic_concierge_does_not_require_a_public_hall(): void
    {
        $this->get(route('public.concierge'))
            ->assertRedirect('/contact?chat=1');

        Livewire::withQueryParams(['chat' => '1'])
            ->test(PublicChatWidget::class)
            ->assertSet('isOpen', true)
            ->assertSeeHtml('<strong>Riwaj Grand AI Concierge</strong>')
            ->assertDontSee('Always Online')
            ->set('newMessage', '<script>alert(1)</script>')
            ->call('sendMessage')
            ->assertSeeHtml('&lt;script&gt;alert(1)&lt;/script&gt;')
            ->assertDontSeeHtml('<script>alert(1)</script>');
    }

    public function test_home_event_planning_links_to_vendor_marketplace(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('public.vendors', ['category' => 'wedding-planners']), false)
            ->assertSee('Browse Event Planners');
    }
}
