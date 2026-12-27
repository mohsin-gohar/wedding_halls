<?php

namespace Tests\Feature;

use App\Livewire\AdminDashboard;
use App\Models\AuditLog;
use App\Models\ContactInquiry;
use App\Models\PlatformTask;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class AdminTaskReadBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_get_does_not_reconcile_operational_tasks(): void
    {
        $admin = User::factory()->create(['tenant_id' => null, 'role' => 'ROLE_SUPER_ADMIN']);
        Tenant::create([
            'name' => 'Synthetic KYC Venue',
            'slug' => 'synthetic-task-read-boundary',
            'email' => 'synthetic-kyc@example.test',
            'phone' => '03000000000',
            'city' => 'Lahore',
            'verification_status' => 'PENDING',
        ]);
        ContactInquiry::create([
            'name' => 'Synthetic Inquiry',
            'email' => 'synthetic-inquiry@example.test',
            'phone' => '03000000001',
            'city' => 'Lahore',
            'message' => 'Isolated test fixture.',
            'status' => 'NEW',
        ]);

        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->get('/admin/dashboard?tab=tasks')->assertOk();
        Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('setTab', 'tasks')
            ->assertSee('synthetic-inquiry@example.test');

        $this->assertSame(0, PlatformTask::count());
        $this->assertSame(0, AuditLog::where('action', 'RECOVER_PLATFORM_TASKS')->count());

        Mail::fake();
        $component = Livewire::actingAs($admin)->test(AdminDashboard::class)
            ->call('setTab', 'tasks')
            ->assertSee('Recover pending tasks')
            ->assertViewHas('unlinkedNewInquiriesCount', 1)
            ->call('recoverInboxTasks')
            ->assertSet('feedbackMessage', 'Recovered 1 KYC and 1 inquiry tasks.')
            ->assertViewHas('unlinkedNewInquiriesCount', 0);
        $this->assertSame(2, PlatformTask::count());
        $this->assertSame(1, AuditLog::where('action', 'RECOVER_PLATFORM_TASKS')->count());

        $component->call('recoverInboxTasks')
            ->assertSet('feedbackMessage', 'Recovered 0 KYC and 0 inquiry tasks.');
        $this->assertSame(2, PlatformTask::count());
        Mail::assertNothingSent();
    }

    public function test_recovery_is_role_checked_serialized_and_bounded(): void
    {
        $admin = User::factory()->create(['tenant_id' => null, 'role' => 'ROLE_SUPER_ADMIN']);
        for ($i = 0; $i < 55; $i++) {
            Tenant::create([
                'name' => 'Synthetic KYC Venue '.$i,
                'slug' => 'synthetic-kyc-'.$i,
                'email' => 'synthetic-kyc-'.$i.'@example.test',
                'phone' => '03000000000',
                'city' => 'Lahore',
                'verification_status' => 'PENDING',
            ]);
        }

        $component = Livewire::actingAs($admin)->test(AdminDashboard::class);
        $lock = Cache::lock('platform:recover-inbox-tasks', 120);
        $this->assertTrue($lock->get());
        try {
            $component->call('recoverInboxTasks')
                ->assertSet('errorMessage', 'Task recovery is already running. Please wait and refresh the task desk.');
            $this->assertSame(0, PlatformTask::count());
        } finally {
            $lock->release();
        }

        $component->call('recoverInboxTasks')
            ->assertSet('feedbackMessage', 'Recovered 50 KYC and 0 inquiry tasks.');
        $this->assertSame(50, PlatformTask::count());
        $component->call('recoverInboxTasks')
            ->assertSet('feedbackMessage', 'Recovered 5 KYC and 0 inquiry tasks.');
        $this->assertSame(55, PlatformTask::count());

        $admin->update(['role' => 'ROLE_CUSTOMER']);
        $this->actingAs($admin->fresh());
        $component->call('recoverInboxTasks')->assertForbidden();
        $this->assertSame(55, PlatformTask::count());
    }
}
