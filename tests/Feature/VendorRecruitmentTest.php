<?php

namespace Tests\Feature;

use App\Livewire\AdminDashboard;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\PublicVendors;
use App\Livewire\VendorRecruitment;
use App\Livewire\VendorRecruitmentAdmin;
use App\Models\AuditLog;
use App\Models\LeadAttribution;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Models\VendorRecruitmentApplication;
use App\Services\ClamAvScannerService;
use App\Services\SubscriptionService;
use App\Services\VendorRecruitmentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class VendorRecruitmentTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'ROLE_SUPER_ADMIN', 'status' => 'ACTIVE']);
    }

    /** @return array<string, mixed> */
    private function applicationPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ayesha Khan',
            'business_name' => 'Ayesha Photography',
            'email' => 'ayesha@example.com',
            'phone' => '+92 300 1234567',
            'city' => 'Lahore',
            'vendor_category_id' => null,
            'category_slug' => 'photography',
            'services' => 'Wedding photography and video',
            'message' => 'We would like to join.',
            'website_honeypot' => null,
            'documents' => [],
            'attribution' => [],
        ], $overrides);
    }

    public function test_public_application_is_validated_duplicate_protected_and_attributed(): void
    {
        Livewire::test(VendorRecruitment::class)
            ->set('name', 'Ayesha Khan')
            ->set('businessName', 'Ayesha Photography')
            ->set('email', 'ayesha@example.com')
            ->set('phone', '+92 300 1234567')
            ->set('city', 'Lahore')
            ->set('services', 'Wedding photography')
            ->call('submit')
            ->assertHasNoErrors();

        $application = VendorRecruitmentApplication::query()->where('email', 'ayesha@example.com')->firstOrFail();
        $this->assertSame('PENDING', $application->status);
        $this->assertNotNull($application->phone_hash);
        $this->assertTrue(LeadAttribution::query()->where('lead_type', 'VENDOR_RECRUITMENT')->where('lead_id', (string) $application->id)->exists());

        // Duplicate emails are rejected server-side, not merely by HTML.
        Livewire::test(VendorRecruitment::class)
            ->set('name', 'Duplicate Application')
            ->set('businessName', 'Duplicate Business')
            ->set('email', 'ayesha@example.com')
            ->set('phone', '+92 300 9999999')
            ->call('submit')
            ->assertSet('error', 'An application with this email address already exists.');
    }

    public function test_disabled_scanner_holds_new_attachments_but_preserves_text_only_applications(): void
    {
        config(['services.clamav.enabled' => false]);

        $submission = Livewire::test(VendorRecruitment::class)
            ->assertSee('Document uploads are temporarily paused.')
            ->set('name', 'Upload Check')
            ->set('businessName', 'Upload Test Studio')
            ->set('email', 'upload-held@example.test')
            ->set('phone', '+92 300 1212345')
            ->set('documents', [UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\n%%EOF\n")])
            ->call('submit')
            ->assertHasErrors(['documents.0']);

        $this->assertDatabaseMissing('vendor_recruitment_applications', ['email' => 'upload-held@example.test']);

        $submission->set('documents', [])->call('submit')->assertSet('isSubmitted', true);
        $this->assertDatabaseHas('vendor_recruitment_applications', ['email' => 'upload-held@example.test']);
    }

    public function test_application_records_verified_clean_only_after_positive_scan(): void
    {
        config(['services.clamav.enabled' => true, 'services.clamav.mode' => 'socket']);
        $this->mock(ClamAvScannerService::class)
            ->shouldReceive('scan')->once()->andReturn(['clean' => true, 'status' => 'CLEAN']);
        Storage::fake('local');

        Livewire::test(VendorRecruitment::class)
            ->set('name', 'Scanned Upload')
            ->set('businessName', 'Synthetic Verified Studio')
            ->set('email', 'upload-scanned@example.test')
            ->set('phone', '+92 300 1212346')
            ->set('documents', [UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\n%%EOF\n")])
            ->call('submit')
            ->assertSet('isSubmitted', true);

        $document = VendorRecruitmentApplication::where('email', 'upload-scanned@example.test')->firstOrFail()->documents[0];
        $this->assertTrue(VendorRecruitmentApplication::documentHasVerifiedScan($document));
        Storage::disk('local')->assertExists($document['path']);
    }

    public function test_recruitment_does_not_accept_permissive_scanner_fallback(): void
    {
        config(['services.clamav.enabled' => true, 'services.clamav.mode' => 'socket', 'services.clamav.fail_closed' => false]);
        $this->mock(ClamAvScannerService::class)
            ->shouldReceive('scan')->once()->andReturn(['clean' => true, 'status' => 'SCANNER_BYPASSED']);

        Livewire::test(VendorRecruitment::class)
            ->set('name', 'Scanner Fallback')
            ->set('businessName', 'Synthetic Fallback Studio')
            ->set('email', 'upload-fallback@example.test')
            ->set('phone', '+92 300 1212347')
            ->set('documents', [UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\n%%EOF\n")])
            ->call('submit')
            ->assertHasErrors(['documents.0']);

        $this->assertDatabaseMissing('vendor_recruitment_applications', ['email' => 'upload-fallback@example.test']);
    }

    public function test_application_with_document_fails_closed_if_scanner_is_unavailable(): void
    {
        config([
            'services.clamav.enabled' => true,
            'services.clamav.fail_closed' => true,
            'services.clamav.mode' => 'socket',
            'services.clamav.socket' => sys_get_temp_dir().'/riwaj-unavailable-'.bin2hex(random_bytes(8)).'.sock',
        ]);

        Livewire::test(VendorRecruitment::class)
            ->set('name', 'Upload Check')
            ->set('businessName', 'Upload Test Studio')
            ->set('email', 'upload-check@example.com')
            ->set('phone', '+92 300 1112233')
            ->set('documents', [UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\n%%EOF\n")])
            ->call('submit')
            ->assertHasErrors(['documents.0'])
            ->assertSee('Upload rejected per fail-closed security policy.');

        $this->assertDatabaseMissing('vendor_recruitment_applications', ['email' => 'upload-check@example.com']);
    }

    public function test_duplicate_phone_and_honeypot_are_blocked(): void
    {
        app(VendorRecruitmentService::class)->submit($this->applicationPayload());

        try {
            app(VendorRecruitmentService::class)->submit($this->applicationPayload([
                'email' => 'different@example.com',
                'phone' => '+92-300-1234567',
            ]));
            $this->fail('Duplicate phone was accepted.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('An application with this phone number already exists.', $exception->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        app(VendorRecruitmentService::class)->submit($this->applicationPayload([
            'email' => 'bot@example.com',
            'phone' => '+92 300 9999999',
            'website_honeypot' => 'https://spam.example',
        ]));
    }

    public function test_admin_review_transitions_onboarding_documents_assignment_audit_and_conversion_reporting(): void
    {
        $admin = $this->admin();
        $application = app(VendorRecruitmentService::class)->submit($this->applicationPayload());
        $service = app(VendorRecruitmentService::class);

        $component = Livewire::actingAs($admin)->test(VendorRecruitmentAdmin::class);
        $component->call('setStatus', $application->id, 'REVIEWING')
            ->call('addNote', $application->id); // no note; no mutation

        $component->set('noteDrafts.'.$application->id, 'Check verified business proof.')
            ->call('addNote', $application->id);

        $component->call('toggleOnboarding', $application->id, 'profile_completed', true)
            ->call('toggleOnboarding', $application->id, 'documents_verified', true);

        $service->transition($application->id, 'ONBOARDING', $admin->id);
        $service->transition($application->id, 'APPROVED', $admin->id);

        $fresh = $application->fresh();
        $this->assertSame('APPROVED', $fresh->status);
        $this->assertSame(25, $fresh->profile_completion);
        $this->assertSame('Check verified business proof.', $fresh->admin_notes);
        $this->assertNotEmpty($fresh->audit_history);
        $this->assertTrue(AuditLog::query()->where('action', 'VENDOR_RECRUITMENT_APPLICATION_SUBMITTED')->exists());
    }

    public function test_rejection_reason_and_marketplace_requirements_are_enforced(): void
    {
        $application = app(VendorRecruitmentService::class)->submit($this->applicationPayload());
        $admin = $this->admin();
        $tenantCount = Tenant::query()->count();

        app(VendorRecruitmentService::class)->transition($application->id, 'REJECTED', $admin->id, 'Required documents were not verified.');

        $fresh = $application->fresh();
        $this->assertSame('REJECTED', $fresh->status);
        $this->assertSame('Required documents were not verified.', $fresh->rejection_reason);
        $this->assertSame($tenantCount, Tenant::query()->count());
        $this->assertNull($fresh->converted_tenant_id);
    }

    public function test_review_drafts_belong_to_one_application_and_rejection_requires_a_reason(): void
    {
        $service = app(VendorRecruitmentService::class);
        $first = $service->submit($this->applicationPayload());
        $second = $service->submit($this->applicationPayload([
            'email' => 'second-review@example.test',
            'phone' => '+92 300 9999888',
        ]));
        $reviewer = Livewire::actingAs($this->admin())->test(VendorRecruitmentAdmin::class);

        $reviewer
            ->set('noteDrafts.'.$first->id, 'Private note for the first applicant')
            ->set('rejectionReasons.'.$first->id, 'A reason for the first applicant only')
            ->call('setStatus', $second->id, 'REVIEWING')
            ->call('reject', $second->id)
            ->assertHasErrors(['rejectionReasons.'.$second->id]);

        $this->assertNull($second->fresh()->admin_notes);
        $this->assertSame('REVIEWING', $second->fresh()->status);
        $this->assertNull($first->fresh()->admin_notes);

        $reviewer
            ->call('addNote', $first->id)
            ->set('rejectionReasons.'.$second->id, 'Second business name did not match its documentation.')
            ->call('reject', $second->id)
            ->assertHasNoErrors();

        $this->assertSame('Private note for the first applicant', $first->fresh()->admin_notes);
        $this->assertSame('Second business name did not match its documentation.', $second->fresh()->rejection_reason);
    }

    public function test_category_selection_counts_at_submission_and_admin_reassignment_updates_document_requirements(): void
    {
        $photo = VendorCategory::create(['name' => 'Photography', 'slug' => 'photography', 'booking_mode' => 'REQUEST_QUOTE', 'is_active' => true]);
        $transport = VendorCategory::create(['name' => 'Transport', 'slug' => 'transport', 'booking_mode' => 'REQUEST_QUOTE', 'is_active' => true]);
        $application = app(VendorRecruitmentService::class)->submit($this->applicationPayload(['vendor_category_id' => $photo->id]));

        $this->assertTrue($application->onboarding_checklist['category_assigned']);
        $this->assertSame(13, $application->profile_completion);
        $this->assertContains('Portfolio samples', $application->document_requirements);

        Livewire::actingAs($this->admin())->test(VendorRecruitmentAdmin::class)
            ->call('assignCategory', $application->id, (string) $transport->id)
            ->assertHasNoErrors();

        $this->assertContains('Driver/vehicle records', $application->fresh()->document_requirements);
        $this->assertNotContains('Portfolio samples', $application->fresh()->document_requirements);
        $this->assertSame(13, $application->fresh()->profile_completion);
    }

    public function test_guest_application_signup_verification_and_trial_expiry_do_not_bypass_launch_rules(): void
    {
        $this->seed();
        config(['platform.billing_enabled' => false, 'platform.free_access_days' => 30]);
        Mail::fake();
        Http::fake();

        $email = 'pilot-workflow-owner@example.test';
        $business = 'Pilot Workflow Photography';
        $password = 'pilot-test-password';
        $photo = VendorCategory::query()->where('slug', 'photography')->firstOrFail();
        $admin = $this->admin();
        SubscriptionPlan::query()->update(['trial_days' => 0]);

        $this->travelTo(Carbon::parse('2026-12-19 09:00:00'));

        try {
            $this->assertGuest();
            $initialTenantCount = Tenant::query()->count();
            Livewire::test(VendorRecruitment::class)
                ->set('name', 'Pilot Workflow Owner')
                ->set('businessName', $business)
                ->set('email', $email)
                ->set('phone', '+92 300 8756432')
                ->set('city', 'Karachi')
                ->set('vendorCategoryId', $photo->id)
                ->call('submit')
                ->assertHasNoErrors()
                ->assertSee('Application submitted.')
                ->assertSee('does not create an account, listing, or payment');

            $application = VendorRecruitmentApplication::query()->where('email', $email)->firstOrFail();
            Livewire::actingAs($admin)->test(VendorRecruitmentAdmin::class)
                ->call('setStatus', $application->id, 'APPROVED')
                ->assertHasNoErrors();

            $this->assertSame($initialTenantCount, Tenant::query()->count());
            $this->assertDatabaseMissing('users', ['email' => $email]);
            $this->assertNull($application->fresh()->converted_tenant_id);

            Auth::logout();
            $this->travelTo(Carbon::parse('2026-12-20 09:00:00'));
            Livewire::test(Register::class)
                ->assertSee('starts when you register')
                ->set('vendorCategoryId', $photo->id)
                ->set('hallName', $business)
                ->set('ownerName', 'Pilot Workflow Owner')
                ->set('email', $email)
                ->set('city', 'Karachi')
                ->set('phone', '+92 300 8756432')
                ->set('password', $password)
                ->set('password_confirmation', $password)
                ->call('register')
                ->assertHasNoErrors();

            $owner = User::query()->where('email', $email)->firstOrFail();
            $tenant = $owner->tenant;
            $expiry = Carbon::parse('2027-01-19 09:00:00');
            $this->assertEquals($expiry, $tenant->subscription_expires_at);
            $this->assertSame('PENDING', $tenant->verification_status);
            $tenant->update(['marketplace_visible' => false]);

            Livewire::actingAs($admin)->test(VendorRecruitmentAdmin::class)
                ->call('linkConvertedTenant', $application->id, $tenant->id)
                ->assertHasErrors(['conversion.'.$application->id]);
            $this->assertNull($application->fresh()->converted_tenant_id);

            $this->travelTo(Carbon::parse('2026-12-30 09:00:00'));
            Livewire::actingAs($admin)->test(AdminDashboard::class)
                ->call('approveVendor', $tenant->id)
                ->assertHasNoErrors()
                ->assertSet('feedbackMessage', "Vendor [{$business}] has passed KYC. Marketplace directory opt-in is still off.");
            Livewire::actingAs($admin)->test(VendorRecruitmentAdmin::class)
                ->call('linkConvertedTenant', $application->id, $tenant->id)
                ->call('setStatus', $application->id, 'ONBOARDING')
                ->assertHasNoErrors();

            $this->assertSame($tenant->id, $application->fresh()->converted_tenant_id);
            $this->assertEquals($expiry, $tenant->fresh()->subscription_expires_at);
            $this->assertFalse($tenant->fresh()->marketplace_visible);
            $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'VENDOR_RECRUITMENT']);

            Auth::logout();
            $profile = route('public.vendor-profile', $tenant->slug);
            Livewire::test(PublicVendors::class)->set('search', $business)->assertDontSee($business);
            $this->get($profile)->assertNotFound();
            $this->get(route('sitemap'))->assertOk()->assertDontSee($profile, false);

            // Fixture stands for a separately approved listing opt-in, not an admin UI action.
            $tenant->update(['marketplace_visible' => true]);
            Livewire::test(PublicVendors::class)->set('search', $business)->assertSee($business);
            $this->get($profile)->assertOk()->assertSee($business);
            $this->get(route('sitemap'))->assertOk()->assertSee($profile, false);

            // Withdrawal removes the listing immediately but preserves the application.
            $tenant->update(['marketplace_visible' => false]);
            Livewire::test(PublicVendors::class)->set('search', $business)->assertDontSee($business);
            $this->get($profile)->assertNotFound();
            $this->get(route('sitemap'))->assertOk()->assertDontSee($profile, false);
            $this->assertSame($tenant->id, $application->fresh()->converted_tenant_id);
            $tenant->update(['marketplace_visible' => true]);

            $this->travelTo($expiry->copy()->addDay());
            app(SubscriptionService::class)->checkAndExpireSubscriptions();
            $this->assertSame('GRACE_PERIOD', $tenant->fresh()->subscription_status);
            $this->assertTrue($tenant->fresh()->canAcceptBookings());
            Livewire::test(PublicVendors::class)->set('search', $business)->assertSee($business);

            $this->travelTo($expiry->copy()->addDays(3)->addMinute());
            app(SubscriptionService::class)->checkAndExpireSubscriptions();
            $this->assertSame('EXPIRED', $tenant->fresh()->subscription_status);
            $this->assertFalse($tenant->fresh()->canAcceptBookings());
            Livewire::test(PublicVendors::class)->set('search', $business)->assertDontSee($business);

            Livewire::test(Login::class)
                ->set('email', $email)->set('password', $password)
                ->call('login')->assertHasErrors('email')->assertSee('This venue account is locked');
            $this->assertGuest();
            $this->assertNull($owner->fresh()->last_login_at);
            $this->assertDatabaseHas('vendor_recruitment_applications', ['id' => $application->id, 'converted_tenant_id' => $tenant->id]);
            $this->assertDatabaseMissing('subscription_payments', ['tenant_id' => $tenant->id]);
            Http::assertNothingSent();
        } finally {
            $this->travelBack();
        }
    }

    public function test_non_admin_cannot_access_recruitment_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']))
            ->get(route('admin.vendor-recruitment'))
            ->assertForbidden();
    }
}
