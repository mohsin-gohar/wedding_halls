<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Tenant;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Mockery;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\TestCase;

class NotificationDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_notification_preferences_default_to_opt_in(): void
    {
        $user = User::factory()->create();

        $fresh = $user->fresh();

        // Email is a low-risk channel and stays on; SMS is opt-in and has no
        // consent record until the user explicitly agrees (F23).
        $this->assertTrue($fresh->email_notifications_enabled);
        $this->assertFalse($fresh->sms_notifications_enabled);
        $this->assertNull($fresh->sms_consent_at);
    }

    public function test_log_driver_does_not_mark_sms_as_sent(): void
    {
        config()->set('services.sms.driver', 'log');

        $user = $this->makeUser();
        $notification = app(NotificationService::class)->send(
            $user->id,
            'TEST_NOTIFICATION',
            'Test title',
            'Test message'
        );

        $this->assertNull($notification->fresh()->sms_sent_at);
        Http::assertNothingSent();
    }

    public function test_unconfigured_http_gateway_fails_closed(): void
    {
        config()->set('services.sms.driver', 'http');
        config()->set('services.sms.endpoint', null);

        $notification = app(NotificationService::class)->send(
            $this->makeUser()->id,
            'TEST_NOTIFICATION',
            'Test title',
            'Test message'
        );

        $this->assertNull($notification->fresh()->sms_sent_at);
        Http::assertNothingSent();
    }

    public function test_successful_gateway_response_marks_sms_as_sent(): void
    {
        config()->set('services.sms', [
            'driver' => 'http',
            'endpoint' => 'https://sms.example.test/send',
            'username' => 'gateway-user',
            'password' => 'gateway-pass',
            'sender' => 'RiwajGrand',
            'timeout' => 10,
        ]);

        Http::fake([
            'sms.example.test/*' => Http::response(['status' => 'accepted'], 200),
        ]);

        $user = $this->makeUser();
        $notification = app(NotificationService::class)->send(
            $user->id,
            'TEST_NOTIFICATION',
            'Test title',
            'Test message'
        );

        $this->assertNotNull($notification->fresh()->sms_sent_at);
        Http::assertSent(function ($request) use ($user) {
            return $request->url() === 'https://sms.example.test/send'
                && $request['to'] === $user->phone
                && $request['message'] === 'Test message'
                && $request->hasHeader('Authorization');
        });
    }

    public function test_failed_gateway_response_does_not_mark_sms_as_sent(): void
    {
        config()->set('services.sms', [
            'driver' => 'http',
            'endpoint' => 'https://sms.example.test/send',
            'username' => 'gateway-user',
            'password' => 'gateway-pass',
            'sender' => 'RiwajGrand',
            'timeout' => 10,
        ]);

        Http::fake([
            'sms.example.test/*' => Http::response(['status' => 'rejected'], 500),
        ]);

        $notification = app(NotificationService::class)->send(
            $this->makeUser()->id,
            'TEST_NOTIFICATION',
            'Test title',
            'Test message'
        );

        $this->assertNull($notification->fresh()->sms_sent_at);
    }

    public function test_insecure_http_gateway_is_rejected_when_not_explicitly_allowed(): void
    {
        config()->set('services.sms', [
            'driver' => 'http',
            'endpoint' => 'http://sms.example.test/send',
            'username' => 'gateway-user',
            'password' => 'gateway-pass',
            'sender' => 'RiwajGrand',
            'timeout' => 10,
            'allow_insecure' => false,
        ]);

        Http::fake();

        $notification = app(NotificationService::class)->send(
            $this->makeUser()->id,
            'TEST_NOTIFICATION',
            'Test title',
            'Test message'
        );

        // Plaintext HTTP would leak the Basic credentials, so nothing is sent.
        $this->assertNull($notification->fresh()->sms_sent_at);
        Http::assertNothingSent();
    }

    public function test_gateway_reported_rejection_on_http_200_is_not_marked_sent(): void
    {
        config()->set('services.sms', [
            'driver' => 'http',
            'endpoint' => 'https://sms.example.test/send',
            'username' => 'gateway-user',
            'password' => 'gateway-pass',
            'sender' => 'RiwajGrand',
            'timeout' => 10,
        ]);

        Http::fake([
            'sms.example.test/*' => Http::response(['status' => 'rejected', 'reason' => 'INSUFFICIENT_CREDIT'], 200),
        ]);

        $notification = app(NotificationService::class)->send(
            $this->makeUser()->id,
            'TEST_NOTIFICATION',
            'Test title',
            'Test message'
        );

        // Providers often answer 200 even for rejected messages; a rejection
        // in the body must not be recorded as a successful delivery.
        $this->assertNull($notification->fresh()->sms_sent_at);
    }

    public function test_non_delivering_mailer_does_not_mark_email_as_sent(): void
    {
        config()->set('mail.default', 'array');

        $user = User::factory()->create([
            'phone' => '03001234567',
            'email_notifications_enabled' => true,
            'sms_notifications_enabled' => false,
        ]);

        $notification = app(NotificationService::class)->send(
            $user->id,
            'TEST_NOTIFICATION',
            'Test title',
            'Test message'
        );

        $this->assertInstanceOf(Notification::class, $notification);
        $this->assertNull($notification->fresh()->email_sent_at);
    }

    public function test_log_mailer_keeps_in_app_notice_without_composing_email(): void
    {
        config(['mail.default' => 'log']);
        Mail::swap(new MailManager($this->app));

        $composed = 0;
        View::composer('emails.notification', function () use (&$composed): void {
            $composed++;
        });
        $accepted = 0;
        Event::listen(MessageSent::class, function () use (&$accepted): void {
            $accepted++;
        });

        $user = User::factory()->create([
            'email_notifications_enabled' => true,
            'sms_notifications_enabled' => false,
        ]);
        $notification = app(NotificationService::class)->send(
            $user->id,
            'TEST_NOTIFICATION',
            'Private booking notice',
            'Synthetic private content',
            null,
            ['action_url' => 'https://example.test/bookings/1']
        );

        $this->assertSame(0, $composed);
        $this->assertSame(0, $accepted);
        $this->assertSame('Synthetic private content', $notification->fresh()->message);
        $this->assertNull($notification->fresh()->email_sent_at);
    }

    public function test_mixed_smtp_and_log_fallback_is_skipped_before_composing_notification(): void
    {
        config(['mail.default' => 'failover']);
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('__toString')->andReturn('smtp://test-only');
        $transport->shouldReceive('send')->never();
        Mail::swap(new MailManager($this->app));
        Mail::extend('smtp', fn () => $transport);

        $composed = 0;
        View::composer('emails.notification', function () use (&$composed): void {
            $composed++;
        });
        $acceptedByLaravel = 0;
        Event::listen(MessageSent::class, function () use (&$acceptedByLaravel): void {
            $acceptedByLaravel++;
        });

        $user = User::factory()->create([
            'email_notifications_enabled' => true,
            'sms_notifications_enabled' => false,
        ]);
        $notification = app(NotificationService::class)->send(
            $user->id,
            'TEST_NOTIFICATION',
            'Private booking notice',
            'Synthetic private content'
        );

        $this->assertSame(0, $composed);
        $this->assertSame(0, $acceptedByLaravel);
        $this->assertSame('Synthetic private content', $notification->fresh()->message);
        $this->assertNull($notification->fresh()->email_sent_at);
    }

    public function test_direct_transport_acceptance_marks_notification_sent(): void
    {
        config(['mail.default' => 'smtp']);
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()
            ->andReturnUsing(fn ($message, $envelope = null) => new SentMessage($message, $envelope ?? Envelope::create($message)));
        Mail::swap(new MailManager($this->app));
        Mail::extend('smtp', fn () => $transport);

        $user = User::factory()->create([
            'email_notifications_enabled' => true,
            'sms_notifications_enabled' => false,
        ]);
        $notification = app(NotificationService::class)->send(
            $user->id,
            'TEST_NOTIFICATION',
            'Test title',
            'Test message'
        );

        $this->assertNotNull($notification->fresh()->email_sent_at);
    }

    public function test_direct_transport_failure_keeps_notice_and_logs_only_sanitized_context(): void
    {
        config(['mail.default' => 'smtp']);
        $transport = Mockery::mock(TransportInterface::class);
        $transport->shouldReceive('send')->once()->andThrow(new TransportException('Synthetic confidential SMTP diagnostics'));
        Mail::swap(new MailManager($this->app));
        Mail::extend('smtp', fn () => $transport);
        Log::spy();

        $user = User::factory()->create([
            'email_notifications_enabled' => true,
            'sms_notifications_enabled' => false,
        ]);
        $notification = app(NotificationService::class)->send(
            $user->id,
            'TEST_NOTIFICATION',
            'Test title',
            'Test message'
        );

        $this->assertSame('Test message', $notification->fresh()->message);
        $this->assertNull($notification->fresh()->email_sent_at);
        Log::shouldHaveReceived('error')->once()->with('Failed to send email notification', [
            'user_id' => $user->id,
            'notification_id' => $notification->id,
            'error_type' => TransportException::class,
        ]);
    }

    public function test_email_notification_view_renders_with_an_action_button(): void
    {
        $user = new User(['name' => 'Test Recipient']);

        $notification = new Notification([
            'type' => 'TEST_NOTIFICATION',
            'title' => 'Booking Confirmed',
            'message' => 'Your event is confirmed.',
            'data' => ['action_url' => 'https://example.test/bookings/1'],
        ]);

        $html = view('emails.notification', [
            'user' => $user,
            'notification' => $notification,
        ])->render();

        $this->assertStringContainsString('Booking Confirmed', $html);
        $this->assertStringContainsString('Hello Test Recipient', $html);
        $this->assertStringContainsString('Your event is confirmed.', $html);
        $this->assertStringContainsString('View Details', $html);
        $this->assertStringContainsString('https://example.test/bookings/1', $html);
    }

    public function test_notification_inherits_the_recipient_tenant_when_omitted(): void
    {
        $tenant = Tenant::create([
            'name' => 'Notification Tenant',
            'slug' => 'notification-'.uniqid(),
            'email' => 'notification-'.uniqid().'@example.test',
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'is_active' => true,
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_TENANT_OWNER',
            'email_notifications_enabled' => false,
            'sms_notifications_enabled' => false,
        ]);

        $notification = app(NotificationService::class)->send(
            $user->id,
            'TENANT_TEST',
            'Tenant notification',
            'Correct tenant context'
        );

        $this->assertSame($tenant->id, $notification->tenant_id);
    }

    public function test_notification_cannot_be_written_to_another_tenant_context(): void
    {
        $tenant = Tenant::create([
            'name' => 'Notification Tenant',
            'slug' => 'notification-'.uniqid(),
            'email' => 'notification-'.uniqid().'@example.test',
            'verification_status' => 'APPROVED',
            'subscription_status' => 'ACTIVE',
            'is_active' => true,
        ]);
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'role' => 'ROLE_TENANT_OWNER',
            'email_notifications_enabled' => false,
            'sms_notifications_enabled' => false,
        ]);

        $this->expectException(\InvalidArgumentException::class);

        app(NotificationService::class)->send(
            $user->id,
            'TENANT_TEST',
            'Tenant notification',
            'Wrong tenant context',
            '00000000-0000-4000-8000-000000000001'
        );
    }

    private function makeUser(): User
    {
        return User::factory()->create([
            'phone' => '03001234567',
            'email_notifications_enabled' => false,
            'sms_notifications_enabled' => true,
            // Explicit consent is required before any SMS leaves the app (F23).
            'sms_consent_at' => now(),
        ]);
    }
}
