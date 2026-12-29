<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Hall;
use App\Models\Tenant;
use App\Models\Venue;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Console\Command\Command;
use Tests\TestCase;

class SharedHostingSchedulerTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduler_runs_due_lifecycle_commands_in_process_and_preserves_cadence(): void
    {
        $this->travelTo(Carbon::parse('2026-11-24 12:00:00', config('app.timezone')));

        $tenant = Tenant::create([
            'name' => 'Scheduler Booking Venue',
            'slug' => 'scheduler-booking-venue',
            'email' => 'scheduler-booking@example.test',
            'subscription_status' => 'ACTIVE',
            'verification_status' => 'APPROVED',
            'subscription_expires_at' => now()->addMonth(),
            'is_active' => true,
        ]);
        $expiredTenant = Tenant::create([
            'name' => 'Scheduler Expired Venue',
            'slug' => 'scheduler-expired-venue',
            'email' => 'scheduler-expired@example.test',
            'subscription_status' => 'ACTIVE',
            'verification_status' => 'APPROVED',
            'subscription_expires_at' => now()->subDays(5),
            'is_active' => true,
        ]);
        $venue = Venue::create([
            'tenant_id' => $tenant->id,
            'name' => 'Scheduler Complex',
            'slug' => 'scheduler-complex',
            'city' => 'Karachi',
        ]);
        $hall = Hall::create([
            'tenant_id' => $tenant->id,
            'venue_id' => $venue->id,
            'name' => 'Scheduler Hall',
            'base_rent' => 100000,
        ]);
        $booking = Booking::create([
            'tenant_id' => $tenant->id,
            'hall_id' => $hall->id,
            'customer_name' => 'Synthetic Customer',
            'customer_phone' => '03001234567',
            'event_date' => now()->addDays(10)->toDateString(),
            'slot_type' => 'EVENING',
            'status' => 'HOLD',
            'hold_expires_at' => now()->subMinute(),
            'grand_total' => 100000,
        ]);

        $this->skipBackupAndAssertCallbacks();
        Event::fake([ScheduledTaskFailed::class]);

        // Midday: the hourly hold expiry is due, the daily subscription
        // expiry is not. Calling the real scheduler must not spawn PHP.
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertSame('CANCELLED', $booking->fresh()->status);
        $this->assertSame('ACTIVE', $expiredTenant->fresh()->subscription_status);
        Event::assertNotDispatched(ScheduledTaskFailed::class);

        // Midnight: both lifecycle commands are due. Re-running the minute
        // must not repeat any audit or transition.
        $this->travelTo(Carbon::parse('2026-11-25 00:00:00', config('app.timezone')));
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertSame('EXPIRED', $expiredTenant->fresh()->subscription_status);
        $this->assertSame('ACTIVE', $tenant->fresh()->subscription_status);

        $this->artisan('schedule:run')->assertSuccessful();
        Event::assertNotDispatched(ScheduledTaskFailed::class);
        $this->assertSame(1, AuditLog::query()->where('action', 'BOOKING_HOLD_EXPIRED')->where('entity_id', (string) $booking->id)->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'SUBSCRIPTION_EXPIRED')->where('entity_id', (string) $expiredTenant->id)->count());
    }

    public function test_nonzero_lifecycle_command_exit_is_reported_as_scheduled_task_failure(): void
    {
        $this->travelTo(Carbon::parse('2026-11-25 00:00:00', config('app.timezone')));
        $this->skipBackupAndAssertCallbacks();

        // Register test-only failures under the real command names.
        // schedule:run must call them through its normal in-process path.
        $kernel = app(Kernel::class);
        $kernel->registerCommand((new Command('subscriptions:check-expiry'))->setCode(fn (): int => 7));
        $kernel->registerCommand((new Command('bookings:expire-holds'))->setCode(fn (): int => 8));

        Event::fake([ScheduledTaskFailed::class]);
        $this->artisan('schedule:run')->assertSuccessful();

        foreach (['subscriptions:check-expiry', 'bookings:expire-holds'] as $command) {
            Event::assertDispatched(ScheduledTaskFailed::class, fn (ScheduledTaskFailed $failure): bool => $failure->task->getSummaryForDisplay() === $command
                && $failure->exception->getMessage() === 'Scheduled '.$command.' failed.');
        }
    }

    private function skipBackupAndAssertCallbacks(): void
    {
        $events = collect(app(Schedule::class)->events())->keyBy(fn ($event) => $event->getSummaryForDisplay());

        foreach (['subscriptions:check-expiry' => '0 0 * * *', 'bookings:expire-holds' => '0 * * * *'] as $name => $expression) {
            $this->assertInstanceOf(CallbackEvent::class, $events->get($name));
            $this->assertSame($expression, $events->get($name)->expression);
        }

        // The backup already has a dedicated recovery test. Avoid creating
        // an encrypted archive from this disposable transaction.
        $backup = $events->get('encrypted-database-backup');
        $this->assertInstanceOf(CallbackEvent::class, $backup);
        $backup->skip(fn (): bool => true);
    }
}
