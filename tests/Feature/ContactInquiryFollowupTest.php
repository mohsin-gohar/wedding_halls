<?php

namespace Tests\Feature;

use App\Livewire\AdminDashboard;
use App\Livewire\PublicContact;
use App\Models\ContactInquiry;
use App\Models\PlatformTask;
use App\Models\User;
use App\Support\PlatformMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class ContactInquiryFollowupTest extends TestCase
{
    use RefreshDatabase;

    private function submit(string $email, string $phone): ContactInquiry
    {
        Livewire::test(PublicContact::class)
            ->set('name', 'Synthetic Same Name')
            ->set('email', $email)
            ->set('phone', $phone)
            ->set('city', 'Lahore')
            ->set('message', 'Synthetic wedding inquiry for local QA only.')
            ->call('submitInquiry')
            ->assertHasNoErrors()
            ->assertSet('isSubmitted', true);

        return ContactInquiry::query()->where('email', $email)->sole();
    }

    private function admin(): User
    {
        return User::factory()->create(['tenant_id' => null, 'role' => 'ROLE_SUPER_ADMIN']);
    }

    public function test_admin_recovers_failed_task_without_merging_same_name_inquiries(): void
    {
        $fail = true;
        PlatformTask::creating(function (PlatformTask $task) use (&$fail): void {
            if ($fail && $task->category === 'CUSTOMER_INQUIRY' && str_contains((string) $task->notes, 'second@example.test')) {
                throw new RuntimeException('Synthetic task write failure');
            }
        });

        $first = $this->submit('first@example.test', '03000000001');
        $second = $this->submit('second@example.test', '03000000002');
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, ContactInquiry::count());
        $this->assertSame(1, PlatformTask::where('category', 'CUSTOMER_INQUIRY')->count());

        $fail = false;
        $admin = $this->admin();
        $component = Livewire::actingAs($admin)->test(AdminDashboard::class)->assertStatus(200);
        $this->assertSame(1, PlatformTask::where('category', 'CUSTOMER_INQUIRY')->count(), 'Opening the dashboard must not create a follow-up task.');
        $component->call('setTab', 'tasks')
            ->assertViewHas('unlinkedNewInquiriesCount', 1)
            ->call('recoverInboxTasks')
            ->assertHasNoErrors()
            ->assertViewHas('unlinkedNewInquiriesCount', 0);
        $this->assertSame(2, PlatformTask::where('category', 'CUSTOMER_INQUIRY')->count(), 'A separate inquiry must have its own follow-up task after recovery.');
        Livewire::actingAs($admin)->test(AdminDashboard::class)->assertStatus(200)
            ->call('recoverInboxTasks')->assertHasNoErrors();
        $this->assertSame(2, PlatformTask::where('category', 'CUSTOMER_INQUIRY')->count(), 'Repeated explicit recovery must not duplicate tasks.');
        $this->assertNotSame($first->followupTask()->sole()->id, $second->followupTask()->sole()->id);
        $this->assertSame($first->id, $first->followupTask()->sole()->contact_inquiry_id);
        $this->assertSame($second->id, $second->followupTask()->sole()->contact_inquiry_id);
    }

    public function test_explicit_admin_status_updates_only_the_selected_inquiry_and_survives_reload(): void
    {
        Mail::fake();
        $this->assertSame(0, PlatformMetrics::snapshot()['pendingTasksCount']);
        $first = $this->submit('first@example.test', '03000000001');
        $second = $this->submit('second@example.test', '03000000002');
        $firstTask = $first->followupTask()->sole();
        $admin = $this->admin();
        $component = Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('setTab', 'tasks')
            ->assertSee('Concierge Inquiry Inbox')
            ->assertSee('first@example.test')
            ->assertSee('second@example.test')
            ->assertViewHas('newContactInquiriesCount', 2)
            ->assertViewHas('pendingTasksCount', 2);

        // Generic task controls must not falsely record an actual customer contact.
        $component->call('toggleTask', $firstTask->id)
            ->assertSet('errorMessage', 'Update the linked inquiry in the concierge inbox instead.')
            ->call('deleteTask', $firstTask->id)
            ->assertSet('errorMessage', 'Linked follow-up tasks are retained as inquiry history.');
        $this->assertSame('NEW', $first->fresh()->status);
        $this->assertFalse($firstTask->fresh()->is_completed);

        $component->call('setInquiryStatus', $first->id, 'CONTACTED')
            ->assertHasNoErrors()
            ->assertViewHas('newContactInquiriesCount', 1)
            ->assertViewHas('pendingTasksCount', 1);
        $this->assertSame('CONTACTED', $first->fresh()->status);
        $this->assertSame('NEW', $second->fresh()->status);
        $this->assertTrue($firstTask->fresh()->is_completed);
        $this->assertFalse($second->followupTask()->sole()->is_completed);

        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('setTab', 'tasks')
            ->set('inquiryStatusFilter', 'CONTACTED')
            ->assertViewHas('contactInquiries', fn ($page) => $page->total() === 1 && $page->first()->id === $first->id)
            ->assertViewHas('newContactInquiriesCount', 1)
            ->call('setInquiryStatus', $first->id, 'RESOLVED')
            ->set('inquiryStatusFilter', 'RESOLVED')
            ->assertViewHas('contactInquiries', fn ($page) => $page->total() === 1 && $page->first()->id === $first->id)
            ->call('setInquiryStatus', $first->id, 'NEW')
            ->assertViewHas('newContactInquiriesCount', 2);
        $this->assertFalse($firstTask->fresh()->is_completed);
        $this->assertNull($firstTask->fresh()->completed_at);
        $this->assertSame(2, PlatformTask::where('category', 'CUSTOMER_INQUIRY')->count());
        Mail::assertNothingSent();
    }

    public function test_missing_task_does_not_hide_inquiry_and_resolution_does_not_recreate_it(): void
    {
        $fail = true;
        PlatformTask::creating(function (PlatformTask $task) use (&$fail): void {
            if ($fail && $task->category === 'CUSTOMER_INQUIRY') {
                throw new RuntimeException('Synthetic task write failure');
            }
        });
        $inquiry = $this->submit('missing@example.test', '03000000003');
        $this->assertNull($inquiry->followupTask()->first());

        $admin = $this->admin();
        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('setTab', 'tasks')
            ->assertSee('missing@example.test')
            ->assertViewHas('newContactInquiriesCount', 1)
            ->call('setInquiryStatus', $inquiry->id, 'RESOLVED')
            ->assertViewHas('newContactInquiriesCount', 0);
        $fail = false;
        Livewire::actingAs($admin)->test(AdminDashboard::class)->assertStatus(200);
        $this->assertSame('RESOLVED', $inquiry->fresh()->status);
        $this->assertNull($inquiry->followupTask()->first());

        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('setInquiryStatus', $inquiry->id, 'NEW')
            ->assertViewHas('newContactInquiriesCount', 1);
        $this->assertFalse($inquiry->followupTask()->sole()->is_completed);
    }

    public function test_legacy_manual_task_remains_unlinked_and_role_boundary_is_enforced(): void
    {
        $legacy = PlatformTask::create([
            'title' => 'Customer Inquiry: Synthetic Same Name (Lahore)',
            'category' => 'CUSTOMER_INQUIRY',
            'priority' => 'HIGH',
            'notes' => 'Historical manual task; do not infer contact state.',
        ]);
        $inquiry = $this->submit('separate@example.test', '03000000004');
        Livewire::actingAs($this->admin())->test(AdminDashboard::class)
            ->call('toggleTask', $legacy->id)
            ->assertHasNoErrors();
        $this->assertNull($legacy->fresh()->contact_inquiry_id);
        $this->assertTrue($legacy->fresh()->is_completed);
        $this->assertSame('NEW', $inquiry->fresh()->status);
        $this->assertFalse($inquiry->followupTask()->sole()->is_completed);

        $customer = User::factory()->create(['tenant_id' => null, 'role' => 'ROLE_CUSTOMER']);
        Livewire::actingAs($customer)->test(AdminDashboard::class)->assertForbidden();
    }

    public function test_all_new_inquiries_can_be_paginated_independently_of_task_limit(): void
    {
        for ($i = 1; $i <= 55; $i++) {
            ContactInquiry::create([
                'name' => 'Synthetic inquiry '.$i,
                'email' => 'synthetic-'.$i.'@example.test',
                'phone' => '03000000000',
                'city' => 'Lahore',
                'message' => 'Synthetic pagination fixture only.',
                'status' => 'NEW',
            ]);
        }

        $admin = $this->admin();
        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('setTab', 'tasks')
            ->assertViewHas('newContactInquiriesCount', 55)
            ->assertViewHas('contactInquiries', fn ($page) => $page->total() === 55 && $page->count() === 15)
            ->call('gotoPage', 4, 'inquiryPage')
            ->assertViewHas('contactInquiries', fn ($page) => $page->total() === 55 && $page->count() === 10)
            ->set('inquiryStatusFilter', 'RESOLVED')
            ->assertViewHas('contactInquiries', fn ($page) => $page->total() === 0 && $page->currentPage() === 1);
        $this->assertSame(0, PlatformTask::whereNotNull('contact_inquiry_id')->count());
        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('setTab', 'tasks')
            ->assertViewHas('unlinkedNewInquiriesCount', 55)
            ->call('recoverInboxTasks')
            ->assertViewHas('unlinkedNewInquiriesCount', 5);
        $this->assertSame(50, PlatformTask::whereNotNull('contact_inquiry_id')->count());
        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('setTab', 'tasks')
            ->assertViewHas('unlinkedNewInquiriesCount', 5)
            ->call('recoverInboxTasks')
            ->assertViewHas('unlinkedNewInquiriesCount', 0);
        $this->assertSame(55, PlatformTask::whereNotNull('contact_inquiry_id')->count());
    }
}
