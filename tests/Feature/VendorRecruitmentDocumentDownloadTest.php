<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VendorRecruitmentApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VendorRecruitmentDocumentDownloadTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => 'ROLE_SUPER_ADMIN',
            'status' => 'ACTIVE',
        ]);
    }

    private function applicationWithDocument(string $path = 'vendor-applications/1/cnic.pdf', string $originalName = 'cnic.pdf'): VendorRecruitmentApplication
    {
        $application = VendorRecruitmentApplication::query()->create([
            'name' => 'Owner',
            'business_name' => 'Doc Test Vendor',
            'email' => 'docs-'.uniqid().'@example.com',
            'phone' => '+92300'.random_int(1000000, 9999999),
            'city' => 'Lahore',
            'status' => 'PENDING',
            'documents' => [[
                'path' => $path,
                'original_name' => $originalName,
                'mime_type' => 'application/pdf',
                'size' => 16,
                'scan_status' => VendorRecruitmentApplication::DOCUMENT_SCAN_CLEAN,
            ]],
        ]);

        // normalize stored path to real application id
        $fixedPath = "vendor-applications/{$application->id}/".basename($path);
        $application->forceFill([
            'documents' => [[
                'path' => $fixedPath,
                'original_name' => $originalName,
                'mime_type' => 'application/pdf',
                'size' => 16,
                'scan_status' => VendorRecruitmentApplication::DOCUMENT_SCAN_CLEAN,
            ]],
        ])->save();

        return $application->fresh();
    }

    public function test_super_admin_can_download_private_recruitment_document_with_safe_headers(): void
    {
        Storage::fake('local');
        $application = $this->applicationWithDocument();
        $path = $application->documents[0]['path'];
        Storage::disk('local')->put($path, '%PDF-1.4 test');

        $response = $this->actingAs($this->superAdmin())
            ->get(route('admin.vendor-recruitment.document', ['application' => $application->id, 'document' => 0]));

        $response->assertOk();
        $response->assertDownload('cnic.pdf');
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_legacy_document_is_held_even_for_super_admin(): void
    {
        Storage::fake('local');
        $application = $this->applicationWithDocument();
        $documents = $application->documents;
        $documents[0]['scan_status'] = 'PENDING';
        $application->update(['documents' => $documents]);
        Storage::disk('local')->put($documents[0]['path'], '%PDF-1.4 held');

        $this->actingAs($this->superAdmin())
            ->get(route('admin.vendor-recruitment.document', ['application' => $application->id, 'document' => 0]))
            ->assertForbidden();
        Storage::disk('local')->assertExists($documents[0]['path']);
    }

    public function test_unauthorized_roles_and_guests_cannot_download_private_recruitment_documents(): void
    {
        Storage::fake('local');
        $application = $this->applicationWithDocument();
        Storage::disk('local')->put($application->documents[0]['path'], '%PDF-1.4 test');
        $url = route('admin.vendor-recruitment.document', ['application' => $application->id, 'document' => 0]);

        $this->get($url)->assertRedirect(); // guest redirected to login

        $this->actingAs(User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']))
            ->get($url)
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE']))
            ->get($url)
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'ROLE_VENDOR', 'status' => 'ACTIVE']))
            ->get($url)
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'ROLE_MANAGER', 'status' => 'ACTIVE']))
            ->get($url)
            ->assertForbidden();
    }

    public function test_missing_document_and_missing_file_return_404(): void
    {
        Storage::fake('local');
        $application = $this->applicationWithDocument();

        $this->actingAs($this->superAdmin())
            ->get(route('admin.vendor-recruitment.document', ['application' => $application->id, 'document' => 99]))
            ->assertNotFound();

        $this->actingAs($this->superAdmin())
            ->get(route('admin.vendor-recruitment.document', ['application' => $application->id, 'document' => 0]))
            ->assertNotFound();
    }

    public function test_path_traversal_and_foreign_application_paths_are_rejected(): void
    {
        Storage::fake('local');
        $application = $this->applicationWithDocument();
        $other = $this->applicationWithDocument();

        // File exists but belongs to another application's directory
        $foreignPath = "vendor-applications/{$other->id}/secret.pdf";
        Storage::disk('local')->put($foreignPath, '%PDF-1.4 secret');
        $application->forceFill([
            'documents' => [[
                'path' => $foreignPath,
                'original_name' => 'secret.pdf',
                'mime_type' => 'application/pdf',
                'size' => 10,
                'scan_status' => 'EXTERNAL_SCAN_REQUIRED',
            ]],
        ])->save();

        $this->actingAs($this->superAdmin())
            ->get(route('admin.vendor-recruitment.document', ['application' => $application->id, 'document' => 0]))
            ->assertForbidden();

        // Encoded traversal-like path value stored in DB
        $application->forceFill([
            'documents' => [[
                'path' => "vendor-applications/{$application->id}/../{$other->id}/secret.pdf",
                'original_name' => 'secret.pdf',
                'mime_type' => 'application/pdf',
                'size' => 10,
                'scan_status' => 'EXTERNAL_SCAN_REQUIRED',
            ]],
        ])->save();

        $this->actingAs($this->superAdmin())
            ->get(route('admin.vendor-recruitment.document', ['application' => $application->id, 'document' => 0]))
            ->assertForbidden();
    }

    public function test_public_disk_file_is_not_served_by_private_admin_route_contract(): void
    {
        Storage::fake('local');
        $application = $this->applicationWithDocument();
        $path = $application->documents[0]['path'];

        // Put file only on public disk, not private local disk: download must fail.
        Storage::fake('public');
        Storage::disk('public')->put($path, '%PDF-1.4 public');

        $this->actingAs($this->superAdmin())
            ->get(route('admin.vendor-recruitment.document', ['application' => $application->id, 'document' => 0]))
            ->assertNotFound();
    }

    public function test_download_filename_is_sanitized(): void
    {
        Storage::fake('local');
        $application = $this->applicationWithDocument('vendor-applications/1/cnic.pdf', '../../evil.pdf');
        $path = $application->documents[0]['path'];
        Storage::disk('local')->put($path, '%PDF-1.4 test');

        $response = $this->actingAs($this->superAdmin())
            ->get(route('admin.vendor-recruitment.document', ['application' => $application->id, 'document' => 0]));

        $response->assertOk();
        $response->assertDownload('evil.pdf');
    }
}
