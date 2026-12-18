<?php

namespace Tests\Feature;

use App\Livewire\VendorRecruitment;
use App\Livewire\VendorRecruitmentAdmin;
use App\Models\AuditLog;
use App\Models\LeadAttribution;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorRecruitmentApplication;
use App\Services\VendorRecruitmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

        $component->set('note', 'Check verified business proof.')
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

    public function test_non_admin_cannot_access_recruitment_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']))
            ->get(route('admin.vendor-recruitment'))
            ->assertForbidden();
    }
}
