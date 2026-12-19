<?php

namespace Tests\Feature;

use App\Livewire\VendorCategoryOperations;
use App\Models\PrintProofVersion;
use App\Models\ServiceBooking;
use App\Models\ServiceBookingOperationRecord;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PrintProofVersionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_upload_versions_privately_and_approve_without_rewriting_history(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['services.clamav.enabled' => false]);
        [$actor, $booking, $record] = $this->fixtures();
        $component = Livewire::actingAs($actor)->test(VendorCategoryOperations::class)->call('openBooking', $booking->id);

        $component->call('selectProofRecord', $record->id)
            ->set('proofFile', UploadedFile::fake()->image('first.png'))
            ->call('uploadProof')->assertHasNoErrors()->assertSee('V1');
        $first = $record->printProofVersions()->where('version', 1)->sole();
        Storage::disk('local')->assertExists($first->storagePath());
        Storage::disk('public')->assertMissing($first->storagePath());
        $component->call('approveProof', $record->id, $first->id)->assertHasNoErrors();

        $component->call('selectProofRecord', $record->id)
            ->set('proofFile', UploadedFile::fake()->image('revision.jpg'))
            ->call('uploadProof')->assertHasNoErrors()->assertSee('V2');
        $second = $record->printProofVersions()->where('version', 2)->sole();
        $this->assertNull($second->approved_at);
        $component->call('approveProof', $record->id, $second->id)
            ->assertHasNoErrors()->assertSee('Previously approved');

        $this->assertSame($actor->id, $first->fresh()->approved_by);
        $this->assertSame($actor->id, $second->fresh()->approved_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'PRINT_PROOF_APPROVED', 'entity_id' => $second->id]);
        Storage::disk('local')->assertExists([$first->storagePath(), $second->storagePath()]);

        $this->actingAs($actor)->get(route('vendor.print-proof.download', $first->id))
            ->assertOk()->assertDownload('print-proof-v1.png')
            ->assertHeader('Content-Type', 'application/octet-stream');
    }

    public function test_download_and_upload_do_not_cross_tenants_or_booking_records(): void
    {
        Storage::fake('local');
        [$actor, $booking, $record] = $this->fixtures();
        [$other, $otherBooking] = $this->fixtures();
        $version = PrintProofVersion::create([
            'operation_record_id' => $record->id, 'version' => 1, 'extension' => 'png',
            'original_name' => 'existing.png', 'size_bytes' => 12, 'uploaded_by' => $actor->id,
        ]);
        Storage::disk('local')->put($version->storagePath(), 'fixture');

        $this->actingAs($other)->get(route('vendor.print-proof.download', $version->id))->assertNotFound();
        Livewire::actingAs($other)->test(VendorCategoryOperations::class)->call('openBooking', $otherBooking->id)
            ->call('selectProofRecord', $record->id)->assertNotFound();
        $customer = User::factory()->create(['role' => 'ROLE_CUSTOMER', 'status' => 'ACTIVE']);
        $this->actingAs($customer)->get(route('vendor.print-proof.download', $version->id))->assertRedirect(route('customer.dashboard'));
    }

    public function test_non_document_and_failed_scan_are_not_stored(): void
    {
        Storage::fake('local');
        [$actor, $booking, $record] = $this->fixtures();
        $component = Livewire::actingAs($actor)->test(VendorCategoryOperations::class)->call('openBooking', $booking->id)
            ->call('selectProofRecord', $record->id);
        $component->set('proofFile', UploadedFile::fake()->createWithContent('no.pdf', 'not a PDF'))
            ->call('uploadProof')->assertHasErrors('proofFile');
        config([
            'services.clamav.enabled' => true,
            'services.clamav.fail_closed' => true,
            'services.clamav.mode' => 'daemon',
            'services.clamav.host' => '127.0.0.1',
            'services.clamav.port' => 1,
        ]);
        $component->set('proofFile', UploadedFile::fake()->image('clean.png'))
            ->call('uploadProof')->assertHasErrors('proofFile');
        $this->assertDatabaseCount('print_proof_versions', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('print-proofs'));
    }

    private function fixtures(): array
    {
        $category = VendorCategory::firstOrCreate(['slug' => 'invitations-printing'], ['name' => 'Invitations and printing']);
        $label = Str::lower(Str::random(12));
        $tenant = Tenant::create([
            'name' => 'Printer '.$label, 'slug' => $label, 'email' => $label.'@example.test',
            'vendor_category_id' => $category->id, 'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addMonth(), 'verification_status' => 'APPROVED', 'is_active' => true,
        ]);
        $actor = User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ROLE_TENANT_OWNER', 'status' => 'ACTIVE']);
        $booking = ServiceBooking::create([
            'tenant_id' => $tenant->id, 'vendor_category_id' => $category->id, 'customer_id' => $actor->id,
            'booking_reference' => ServiceBooking::generateReference(), 'event_name' => 'Printed invitations',
            'event_date' => now()->addWeek(), 'status' => 'CONFIRMED', 'quoted_amount' => 5000,
        ]);
        $record = ServiceBookingOperationRecord::create([
            'tenant_id' => $tenant->id, 'service_booking_id' => $booking->id, 'category_slug' => $category->slug,
            'record_type' => 'print_proof', 'title' => 'Invitation proof', 'created_by' => $actor->id,
        ]);

        return [$actor, $booking, $record];
    }
}
