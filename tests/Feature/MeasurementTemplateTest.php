<?php

namespace Tests\Feature;

use App\Livewire\MeasurementTemplates;
use App\Livewire\VendorGarmentCatalog;
use App\Models\GarmentCatalogItem;
use App\Models\MeasurementTemplate;
use App\Models\ServiceBooking;
use App\Models\ServiceBookingOperationRecord;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Services\CategoryWorkflowService;
use App\Services\MeasurementTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MeasurementTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_builds_and_versions_a_template_without_rewriting_booking_measurements(): void
    {
        [$tenant, $owner] = $this->vendor();
        $booking = $this->booking($tenant, $owner);
        $legacy = app(CategoryWorkflowService::class)->addRecord($booking, [
            'record_type' => 'fitting',
            'title' => 'Existing fitting',
            'meta' => ['garment' => 'Legacy garment'],
        ], $owner);

        $page = Livewire::actingAs($owner)->test(MeasurementTemplates::class)
            ->assertSee('No saved measurement templates yet.')
            ->call('startTemplate')
            ->set('name', 'Wedding suit')
            ->set('fields.0.label', 'Waist')
            ->call('addField')
            ->set('fields.1.label', 'Sleeve')
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSee('Template version 1 published.');
        $template = MeasurementTemplate::query()->sole();

        $page->call('startCapture', $template->id)
            ->set('bookingReference', $booking->booking_reference)
            ->set('measurements.0', '81.25')
            ->call('saveMeasurements')
            ->assertHasNoErrors()
            ->assertSee('Measurements added');

        $record = ServiceBookingOperationRecord::query()->where('record_type', 'measurement')->sole();
        $this->assertSame('Waist: 81.25 cm', $record->meta['measurements']);
        $this->assertSame(1, $record->meta['template_version']);

        $page->call('editTemplate', $template->id)
            ->set('fields.0.label', 'Waistband')
            ->set('unit', 'in')
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSee('Template version 2 published.')
            ->call('archive', $template->id)
            ->assertSee('Template archived')
            ->call('restore', $template->id)
            ->assertSee('Template restored');

        $this->assertSame([1, 2], $template->versions()->orderBy('version')->pluck('version')->all());
        $this->assertSame('cm', $template->versions()->where('version', 1)->sole()->unit);
        $this->assertSame('Waist: 81.25 cm', $record->fresh()->meta['measurements']);
        $this->assertSame('Legacy garment', $legacy->fresh()->meta['garment']);
    }

    public function test_templates_are_tenant_scoped_and_read_only_staff_cannot_publish(): void
    {
        [$tenant, $owner] = $this->vendor();
        [, $otherOwner] = $this->vendor();
        $readOnly = User::factory()->create(['role' => 'ROLE_SERVICE_STAFF', 'tenant_id' => $tenant->id]);
        $templateId = $this->publish($owner);

        Livewire::actingAs($otherOwner)->test(MeasurementTemplates::class)
            ->assertDontSee('Private template')
            ->call('archive', $templateId)
            ->assertStatus(404);

        Livewire::actingAs($readOnly)->test(MeasurementTemplates::class)
            ->assertSee('Private template')
            ->assertDontSee('New template')
            ->call('startTemplate')
            ->assertForbidden();

        $this->assertNull(MeasurementTemplate::findOrFail($templateId)->archived_at);
    }

    public function test_non_fashion_and_locked_tenants_cannot_enter(): void
    {
        [, $planner] = $this->vendor('event-planning');
        [$tenant, $owner] = $this->vendor();
        $tenant->update(['subscription_status' => 'EXPIRED']);

        Livewire::actingAs($planner)->test(MeasurementTemplates::class)->assertForbidden();
        Livewire::actingAs($owner)->test(MeasurementTemplates::class)->assertForbidden();
    }

    public function test_capture_rejects_outside_booking_invalid_values_and_stale_versions(): void
    {
        [$tenant, $owner] = $this->vendor();
        [$otherTenant, $otherOwner] = $this->vendor();
        $booking = $this->booking($tenant, $owner);
        $foreignBooking = $this->booking($otherTenant, $otherOwner);
        $templateId = $this->publish($owner);
        $page = Livewire::actingAs($owner)->test(MeasurementTemplates::class);
        $page->call('startCapture', $templateId)
            ->assertDontSee($foreignBooking->booking_reference)
            ->set('bookingReference', $foreignBooking->booking_reference)
            ->set('measurements.0', '40')
            ->call('saveMeasurements')
            ->assertHasErrors('bookingReference')
            ->set('bookingReference', $booking->booking_reference)
            ->set('measurements.0', '-4')
            ->call('saveMeasurements')
            ->assertHasErrors('measurements.0');

        app(MeasurementTemplateService::class)->publish($owner, $templateId, 'New name', 'in', [['label' => 'Length', 'required' => true]], 1);
        $page->set('measurements.0', '42')->call('saveMeasurements')->assertHasErrors('bookingReference');

        $this->assertDatabaseCount('service_booking_operation_records', 0);
    }

    public function test_a_second_edit_cannot_publish_over_an_unseen_version(): void
    {
        [, $owner] = $this->vendor();
        $templateId = $this->publish($owner);
        $first = Livewire::actingAs($owner)->test(MeasurementTemplates::class)->call('editTemplate', $templateId);
        $second = Livewire::actingAs($owner)->test(MeasurementTemplates::class)->call('editTemplate', $templateId);

        $first->set('name', 'Newest')->call('publish')->assertHasNoErrors();
        $second->set('name', 'Stale edit')->call('publish')->assertHasErrors('name');

        $template = MeasurementTemplate::findOrFail($templateId);
        $this->assertSame('Newest', $template->currentVersion->name);
        $this->assertSame(2, $template->versions()->count());
    }

    public function test_garment_catalog_feeds_a_booking_snapshot_without_rewriting_previous_work(): void
    {
        [$tenant, $owner] = $this->vendor();
        [, $other] = $this->vendor();
        [, $otherCategory] = $this->vendor('event-planning');
        $this->actingAs($owner)->get(route('vendor.measurement-templates'))
            ->assertOk()->assertSee(route('vendor.garment-catalog'));
        $this->get(route('vendor.garment-catalog'))->assertOk();
        $this->actingAs($otherCategory)->get(route('vendor.garment-catalog'))->assertForbidden();

        $catalog = Livewire::actingAs($owner)->test(VendorGarmentCatalog::class)
            ->call('start')->set('code', ' leh-01 ')->set('name', 'Ivory lehenga')
            ->call('save')->assertHasNoErrors()->assertSee('LEH-01');
        $item = GarmentCatalogItem::query()->sole();
        $catalog->call('start')->set('code', 'leh-01')->set('name', 'Duplicate')
            ->call('save')->assertHasErrors(['code' => 'unique']);
        $catalog->call('close');

        Livewire::actingAs($other)->test(VendorGarmentCatalog::class)->assertDontSee('Ivory lehenga')
            ->call('start')->set('code', 'OTHER-01')->set('name', 'Other garment')->call('save')->assertHasNoErrors();
        Livewire::actingAs($other)->test(VendorGarmentCatalog::class)
            ->call('changeArchive', $item->id, true)->assertNotFound();

        $booking = $this->booking($tenant, $owner);
        $templateId = $this->publish($owner);
        $page = Livewire::actingAs($owner)->test(MeasurementTemplates::class)
            ->call('startCapture', $templateId)->assertSee('Ivory lehenga')->assertDontSee('OTHER-01')
            ->set('bookingReference', $booking->booking_reference)->set('measurements.0', '44')
            ->set('garmentCode', 'OTHER-01')->call('saveMeasurements')->assertHasErrors('garmentCode')
            ->set('garmentCode', 'leh-01')->call('saveMeasurements')->assertHasNoErrors();

        Livewire::actingAs($owner)->test(VendorGarmentCatalog::class)
            ->call('start', $item->id)->set('name', 'Renamed lehenga')->set('code', 'NEW-CODE')
            ->call('save')->assertHasNoErrors()
            ->call('changeArchive', $item->id, true)->assertSee('Garment archived');
        $this->assertSame('LEH-01', $item->fresh()->code);
        $record = ServiceBookingOperationRecord::query()->sole();
        $this->assertSame('Ivory lehenga (LEH-01)', $record->meta['garment']);

        $page->call('startCapture', $templateId)->assertDontSee('LEH-01')
            ->set('bookingReference', $booking->booking_reference)->set('measurements.0', '45')
            ->set('garmentCode', 'LEH-01')->call('saveMeasurements')->assertHasErrors('garmentCode');
        $this->assertDatabaseCount('service_booking_operation_records', 1);
    }

    private function publish(User $owner): int
    {
        return app(MeasurementTemplateService::class)->publish($owner, null, 'Private template', 'cm', [['label' => 'Size', 'required' => true]])->measurement_template_id;
    }

    private function vendor(string $categorySlug = 'clothing-fashion'): array
    {
        $category = VendorCategory::query()->firstOrCreate(['slug' => $categorySlug], ['name' => $categorySlug, 'booking_mode' => 'REQUEST_QUOTE']);
        $tenant = Tenant::query()->create([
            'name' => $categorySlug.' workshop',
            'slug' => $categorySlug.'-'.uniqid(),
            'is_active' => true,
            'business_type' => 'vendor',
            'vendor_category_id' => $category->id,
            'subscription_status' => 'ACTIVE',
        ]);

        return [$tenant, User::factory()->create(['tenant_id' => $tenant->id, 'role' => 'ROLE_TENANT_OWNER'])];
    }

    private function booking(Tenant $tenant, User $actor): ServiceBooking
    {
        return ServiceBooking::query()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $actor->id,
            'booking_reference' => ServiceBooking::generateReference(),
            'event_name' => 'Fitting',
            'event_type' => 'wedding',
            'event_date' => now()->addDay()->toDateString(),
            'venue' => 'Venue',
            'city' => 'Lahore',
            'guest_count' => 20,
            'quoted_amount' => 1000,
            'discount_amount' => 0,
            'commission_amount' => 0,
            'net_vendor_amount' => 1000,
            'advance_amount' => 0,
            'balance_due' => 1000,
            'status' => 'CONFIRMED',
        ]);
    }
}
