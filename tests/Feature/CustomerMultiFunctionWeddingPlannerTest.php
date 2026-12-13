<?php

namespace Tests\Feature;

use App\Livewire\CustomerEventWorkspace;
use App\Models\ChecklistTemplate;
use App\Models\CustomerEvent;
use App\Models\CustomerEventBudgetLine;
use App\Models\CustomerWedding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerMultiFunctionWeddingPlannerTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        return User::factory()->create(['role' => 'ROLE_CUSTOMER']);
    }

    public function test_customer_can_create_parent_wedding_and_multiple_functions_with_independent_details(): void
    {
        $user = $this->customer();

        Livewire::actingAs($user)
            ->test(CustomerEventWorkspace::class)
            ->set('weddingName', 'Ayesha & Bilal Wedding')
            ->set('weddingDate', now()->addMonths(3)->toDateString())
            ->set('weddingCity', 'Karachi')
            ->set('weddingVenue', 'Riwaj Grand')
            ->set('weddingGuestCount', '600')
            ->set('weddingBudget', '2500000')
            ->call('saveWedding')
            ->assertHasNoErrors();

        $wedding = CustomerWedding::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('Ayesha & Bilal Wedding', $wedding->name);
        $this->assertSame(600, $wedding->guest_count);
        $this->assertSame('2500000.00', (string) $wedding->total_budget);

        $component = Livewire::actingAs($user)->test(CustomerEventWorkspace::class);
        $component->call('selectWedding', $wedding->id);

        $component->set('eventName', 'Mehndi')
            ->set('eventType', 'MEHNDI')
            ->set('eventDate', now()->addMonths(3)->subDay()->toDateString())
            ->set('eventWeddingId', $wedding->id)
            ->set('eventCity', 'Karachi')
            ->set('venueText', 'Family Home')
            ->set('guestCount', '150')
            ->set('estimatedBudget', '300000')
            ->call('saveEvent')
            ->assertHasNoErrors();

        $component->call('openCreateEventModal')
            ->set('eventName', 'Walima')
            ->set('eventType', 'WALIMA')
            ->set('eventDate', now()->addMonths(3)->toDateString())
            ->set('eventWeddingId', $wedding->id)
            ->set('eventCity', 'Lahore')
            ->set('venueText', 'Riwaj Grand')
            ->set('guestCount', '500')
            ->set('estimatedBudget', '1200000')
            ->call('saveEvent')
            ->assertHasNoErrors();

        $mehndi = CustomerEvent::query()->where('name', 'Mehndi')->firstOrFail();
        $walima = CustomerEvent::query()->where('name', 'Walima')->firstOrFail();

        $this->assertSame($wedding->id, $mehndi->customer_wedding_id);
        $this->assertSame($wedding->id, $walima->customer_wedding_id);
        $this->assertNotSame($mehndi->event_date->toDateString(), $walima->event_date->toDateString());
        $this->assertNotSame($mehndi->venue_text, $walima->venue_text);
        $this->assertNotSame($mehndi->guest_count, $walima->guest_count);
        $this->assertNotSame((float) $mehndi->estimated_budget, (float) $walima->estimated_budget);
        $this->assertSame(2, $wedding->events()->count());
    }

    public function test_budget_lines_track_planned_and_actual_and_progress(): void
    {
        $user = $this->customer();
        $wedding = CustomerWedding::create(['user_id' => $user->id, 'name' => 'Wedding', 'total_budget' => 1000000]);
        $event = CustomerEvent::create([
            'user_id' => $user->id,
            'customer_wedding_id' => $wedding->id,
            'name' => 'Baraat',
            'event_type' => 'BARAAT',
            'event_date' => now()->addMonth()->toDateString(),
            'estimated_budget' => 500000,
            'status' => 'PLANNING',
        ]);

        Livewire::actingAs($user)
            ->test(CustomerEventWorkspace::class)
            ->call('selectEvent', $event->id)
            ->set('budgetLineName', 'Catering')
            ->set('budgetLineCategory', 'FOOD')
            ->set('budgetLinePlanned', '300000')
            ->set('budgetLineActual', '250000')
            ->call('addBudgetLine')
            ->assertHasNoErrors()
            ->set('budgetLineName', 'Decor')
            ->set('budgetLineCategory', 'DECOR')
            ->set('budgetLinePlanned', '150000')
            ->set('budgetLineActual', '175000')
            ->call('addBudgetLine')
            ->assertHasNoErrors();

        $this->assertSame(2, CustomerEventBudgetLine::count());
        $progress = $event->fresh()->progress();
        $this->assertSame(450000.0, $progress['planned_total']);
        $this->assertSame(425000.0, $progress['actual_total']);
        $this->assertSame(25000.0, $progress['variance']);
    }

    public function test_checklist_templates_can_be_saved_applied_and_reused(): void
    {
        $user = $this->customer();
        $event = CustomerEvent::create([
            'user_id' => $user->id,
            'name' => 'Mehndi',
            'event_type' => 'MEHNDI',
            'event_date' => now()->addMonth()->toDateString(),
            'status' => 'PLANNING',
        ]);

        $component = Livewire::actingAs($user)
            ->test(CustomerEventWorkspace::class)
            ->call('selectEvent', $event->id)
            ->set('taskTitle', 'Confirm henna artist')
            ->call('addTask')
            ->set('taskTitle', 'Buy dry fruit')
            ->call('addTask')
            ->set('checklistTemplateName', 'Mehndi starter')
            ->call('saveChecklistTemplate')
            ->assertHasNoErrors();

        $template = ChecklistTemplate::query()->where('user_id', $user->id)->where('name', 'Mehndi starter')->firstOrFail();
        $this->assertSame(2, $template->items()->count());

        $other = CustomerEvent::create([
            'user_id' => $user->id,
            'name' => 'Second Mehndi',
            'event_type' => 'MEHNDI',
            'event_date' => now()->addMonths(2)->toDateString(),
            'status' => 'PLANNING',
        ]);

        $component->call('selectEvent', $other->id)
            ->call('applyChecklistTemplate', $template->id)
            ->assertHasNoErrors();

        $this->assertSame(2, $other->tasks()->count());
        $this->assertTrue($other->tasks()->where('title', 'Confirm henna artist')->exists());
    }

    public function test_other_customer_access_is_forbidden(): void
    {
        $owner = $this->customer();
        $intruder = $this->customer();
        $wedding = CustomerWedding::create(['user_id' => $owner->id, 'name' => 'Private Wedding']);

        $component = Livewire::actingAs($intruder)
            ->test(CustomerEventWorkspace::class);

        $component->call('selectWedding', $wedding->id);

        $this->assertNull($component->get('selectedWeddingId'));
        $this->assertStringNotContainsString('Private Wedding', $component->html());
        $this->assertSame(0, CustomerWedding::query()->where('user_id', $intruder->id)->count());
    }
}
