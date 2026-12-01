<?php

namespace Tests\Feature;

use App\Livewire\NotificationCenter;
use App\Models\Notification;
use App\Models\Tenant;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 8 — Notifications & integrations.
 *
 * F23  SMS is opt-in: the legacy flag alone is never consent.
 * Tenant scoping, delivery-status honesty and preference toggles.
 */
class NotificationConsentPhase8Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'status' => 'ACTIVE',
            'phone' => '+92 300 9998877',
        ], $attributes));
    }

    /* ----------------------------------------------------------------- F23 */

    public function test_sms_is_opt_in_by_default(): void
    {
        $user = $this->user();

        $this->assertFalse((bool) $user->sms_notifications_enabled);
        $this->assertNull($user->sms_consent_at);
    }

    public function test_sms_is_not_sent_without_explicit_consent(): void
    {
        Http::fake();

        $user = $this->user(['sms_notifications_enabled' => true]);
        $this->assertNull($user->sms_consent_at);

        config([
            'services.sms' => [
                'driver' => 'http',
                'endpoint' => 'https://sms.example.test/send',
                'username' => 'user',
                'password' => 'secret',
                'sender' => 'RiwajGrand',
            ],
        ]);

        $notification = app(NotificationService::class)->send(
            $user->id,
            'BOOKING_UPDATE',
            'Booking update',
            'Your booking is confirmed.'
        );

        Http::assertNothingSent();
        $this->assertNull($notification->fresh()->sms_sent_at);
    }

    public function test_sms_is_sent_once_consent_is_recorded(): void
    {
        Http::fake(['*' => Http::response(['status' => 'accepted'], 200)]);

        $user = $this->user([
            'sms_notifications_enabled' => true,
            'sms_consent_at' => now(),
        ]);

        config([
            'services.sms' => [
                'driver' => 'http',
                'endpoint' => 'https://sms.example.test/send',
                'username' => 'user',
                'password' => 'secret',
                'sender' => 'RiwajGrand',
            ],
        ]);

        $notification = app(NotificationService::class)->send(
            $user->id,
            'BOOKING_UPDATE',
            'Booking update',
            'Your booking is confirmed.'
        );

        Http::assertSentCount(1);
        $this->assertNotNull($notification->fresh()->sms_sent_at);
    }

    public function test_consent_can_be_granted_and_revoked_from_the_notification_center(): void
    {
        $user = $this->user();

        Livewire::actingAs($user)
            ->test(NotificationCenter::class)
            ->call('enableSmsNotifications');

        $user->refresh();
        $this->assertTrue((bool) $user->sms_notifications_enabled);
        $this->assertNotNull($user->sms_consent_at);

        Livewire::actingAs($user)
            ->test(NotificationCenter::class)
            ->call('disableSmsNotifications');

        $user->refresh();
        $this->assertFalse((bool) $user->sms_notifications_enabled);
        $this->assertNull($user->sms_consent_at);
    }

    /* ------------------------------------------------------------- email */

    public function test_email_notification_respects_the_preference(): void
    {
        Mail::fake();

        $user = $this->user(['email_notifications_enabled' => false]);

        app(NotificationService::class)->send(
            $user->id,
            'BOOKING_UPDATE',
            'Booking update',
            'Your booking is confirmed.'
        );

        Mail::assertNothingSent();
    }

    /* ------------------------------------------------------ tenant scope */

    public function test_notification_cannot_be_assigned_to_a_foreign_tenant(): void
    {
        $tenant = Tenant::query()->firstOrFail();
        $user = $this->user(['tenant_id' => $tenant->id]);

        $otherTenant = Tenant::query()->where('id', '!=', $tenant->id)->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);

        app(NotificationService::class)->send(
            $user->id,
            'BOOKING_UPDATE',
            'Cross tenant',
            'Must not be delivered.',
            $otherTenant->id
        );
    }

    public function test_notification_center_only_lists_the_users_own_rows(): void
    {
        $owner = $this->user();
        $other = $this->user();

        Notification::createNotification($owner->id, 'BOOKING_UPDATE', 'Mine', 'Only mine', $owner->tenant_id);
        Notification::createNotification($other->id, 'BOOKING_UPDATE', 'Theirs', 'Not mine', $other->tenant_id);

        Livewire::actingAs($owner)
            ->test(NotificationCenter::class)
            ->assertSee('Mine')
            ->assertDontSee('Theirs');
    }
}
