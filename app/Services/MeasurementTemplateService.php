<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\GarmentCatalogItem;
use App\Models\MeasurementTemplate;
use App\Models\MeasurementTemplateVersion;
use App\Models\ServiceBooking;
use App\Models\ServiceBookingOperationRecord;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PermissionMatrix;
use App\Support\TenantAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MeasurementTemplateService
{
    public function tenantFor(User $actor, string $permission = 'service-bookings.view'): Tenant
    {
        abort_unless($actor->tenant_id && $actor->status === 'ACTIVE' && ! $actor->isCustomer(), 403);
        abort_unless(PermissionMatrix::userCan($actor, $permission), 403);

        $tenant = Tenant::query()->with('vendorCategory:id,slug')->findOrFail($actor->tenant_id);
        abort_unless($tenant->is_active && $tenant->vendorCategory?->slug === 'clothing-fashion', 403);
        abort_if(TenantAccess::isLocked($tenant), 403, TenantAccess::lockMessage());

        return $tenant;
    }

    public function templates(User $actor): Builder
    {
        return MeasurementTemplate::query()->where('tenant_id', $this->tenantFor($actor)->id);
    }

    public function bookings(User $actor): Builder
    {
        // Service bookings currently have tenant scope, not an assigned branch.
        // Restrict this sensitive workflow to tenant-wide editors when branch
        // assignment prevents the actor from having that breadth of access.
        abort_if($actor->isBranchScoped(), 403);

        return ServiceBooking::query()->where('tenant_id', $this->tenantFor($actor, 'service-bookings.update')->id);
    }

    public function publish(User $actor, ?int $templateId, string $name, string $unit, array $fields, ?int $baseVersion = null): MeasurementTemplateVersion
    {
        $tenant = $this->tenantFor($actor, 'service-bookings.update');
        $name = trim($name);
        $fields = array_values(array_map(function ($field) {
            if (is_array($field) && is_string($field['label'] ?? null)) {
                $field['label'] = trim($field['label']);
            }

            return $field;
        }, $fields));

        $validated = Validator::make(compact('name', 'unit', 'fields'), [
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', Rule::in(['cm', 'in'])],
            'fields' => ['required', 'array', 'min:1', 'max:20'],
            'fields.*' => ['required', 'array:label,required'],
            'fields.*.label' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'fields.*.required' => ['required', 'boolean'],
        ])->validate();

        return DB::transaction(function () use ($tenant, $actor, $templateId, $baseVersion, $validated) {
            $template = $templateId === null
                ? MeasurementTemplate::query()->create(['tenant_id' => $tenant->id])
                : MeasurementTemplate::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($templateId);

            if ($template->archived_at) {
                throw ValidationException::withMessages(['name' => 'Restore this template before publishing a new version.']);
            }

            $latest = $template->versions()->orderByDesc('version')->lockForUpdate()->first();
            if ($templateId !== null && $latest?->version !== $baseVersion) {
                throw ValidationException::withMessages(['name' => 'A newer version was published. Reopen the template before editing.']);
            }

            $version = $template->versions()->create([
                ...$validated,
                'version' => (int) ($latest?->version ?? 0) + 1,
                'created_by' => $actor->id,
            ]);

            AuditLog::log('MEASUREMENT_TEMPLATE_PUBLISHED', 'Measurement template version '.$version->version.' published.', $tenant->id, 'MeasurementTemplate', (string) $template->id);

            return $version;
        });
    }

    public function setArchived(User $actor, int $templateId, bool $archived): void
    {
        $tenant = $this->tenantFor($actor, 'service-bookings.update');

        DB::transaction(function () use ($tenant, $templateId, $archived): void {
            $template = MeasurementTemplate::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($templateId);
            if (($template->archived_at !== null) === $archived) {
                return;
            }

            $template->update(['archived_at' => $archived ? now() : null]);
            AuditLog::log($archived ? 'MEASUREMENT_TEMPLATE_ARCHIVED' : 'MEASUREMENT_TEMPLATE_RESTORED', 'Measurement template availability changed.', $tenant->id, 'MeasurementTemplate', (string) $template->id);
        });
    }

    public function record(User $actor, int $templateId, int $versionNumber, string $reference, array $measurements, string $garmentCode = ''): ServiceBookingOperationRecord
    {
        $tenant = $this->tenantFor($actor, 'service-bookings.update');
        $bookings = $this->bookings($actor);
        $reference = trim($reference);
        $booking = $bookings->where('booking_reference', $reference)->first();

        if (! $booking) {
            throw ValidationException::withMessages(['bookingReference' => 'Choose a booking reference belonging to this business.']);
        }

        $garmentCode = strtoupper(trim($garmentCode));

        return DB::transaction(function () use ($tenant, $actor, $templateId, $versionNumber, $booking, $measurements, $garmentCode) {
            $template = MeasurementTemplate::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($templateId);
            $version = $template->versions()->orderByDesc('version')->lockForUpdate()->firstOrFail();

            if ($template->archived_at || $version->version !== $versionNumber) {
                throw ValidationException::withMessages(['bookingReference' => 'This template changed. Reopen it before entering measurements.']);
            }

            $garment = $garmentCode === '' ? null : GarmentCatalogItem::query()
                ->where('tenant_id', $tenant->id)->where('code', $garmentCode)->whereNull('archived_at')->lockForUpdate()->first();
            if ($garmentCode !== '' && $garment === null) {
                throw ValidationException::withMessages(['garmentCode' => 'Choose an active garment code from your catalog.']);
            }

            $rules = ['measurements' => ['required', 'array:'.implode(',', array_keys($version->fields))]];
            foreach ($version->fields as $index => $field) {
                $rules['measurements.'.$index] = [
                    $field['required'] ? 'required' : 'nullable',
                    'numeric', 'gt:0', 'max:100000', 'decimal:0,3',
                ];
            }
            $labels = [];
            foreach ($version->fields as $index => $field) {
                $labels['measurements.'.$index] = $field['label'].' ('.$version->unit.')';
            }
            $values = Validator::make(compact('measurements'), $rules, [], $labels)->validate()['measurements'];

            $lines = [];
            foreach ($version->fields as $index => $field) {
                if (isset($values[$index]) && $values[$index] !== '') {
                    $lines[] = $field['label'].': '.$values[$index].' '.$version->unit;
                }
            }
            if ($lines === []) {
                throw ValidationException::withMessages(['bookingReference' => 'Enter at least one measurement.']);
            }

            // Record a versioned snapshot rather than a live template reference:
            // edits/archival can never relabel or recalculate booking history.
            return app(CategoryWorkflowService::class)->addRecord($booking, [
                'record_type' => 'measurement',
                'title' => $version->name.' (v'.$version->version.')',
                'meta' => [
                    'garment' => $garment ? $garment->name.' ('.$garment->code.')' : $version->name,
                    'measurements' => implode(' | ', $lines),
                    'template_version' => $version->version,
                    'measured_at' => now()->toDateTimeString(),
                    'measured_by' => $actor->name,
                ],
            ], $actor);
        });
    }
}
