<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\GarmentCatalogItem;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GarmentCatalogService
{
    public function __construct(private readonly MeasurementTemplateService $templates) {}

    public function tenantFor(User $actor, string $permission = 'service-bookings.view'): Tenant
    {
        abort_if($actor->isBranchScoped(), 403);

        return $this->templates->tenantFor($actor, $permission);
    }

    public function items(User $actor): Builder
    {
        return GarmentCatalogItem::query()->where('tenant_id', $this->tenantFor($actor)->id);
    }

    public function save(User $actor, ?int $id, array $values): GarmentCatalogItem
    {
        $tenant = $this->tenantFor($actor, 'service-bookings.update');
        $code = strtoupper(trim($values['code']));
        $name = trim($values['name']);
        $notes = trim($values['notes']);

        return DB::transaction(function () use ($tenant, $id, $code, $name, $notes): GarmentCatalogItem {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $item = $id === null
                ? new GarmentCatalogItem(['tenant_id' => $tenant->id])
                : GarmentCatalogItem::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id);

            if ($item->archived_at) {
                throw ValidationException::withMessages(['name' => 'Restore the garment before editing it.']);
            }

            // An assigned code remains stable and cannot later identify another garment.
            $code = $item->exists ? $item->code : $code;
            $rules = ['required', 'string', 'max:32', 'regex:/\A[A-Z0-9][A-Z0-9._-]*\z/'];
            if (! $item->exists) {
                $rules[] = Rule::unique('garment_catalog_items', 'code')->where('tenant_id', $tenant->id);
            }
            $data = Validator::make(compact('code', 'name', 'notes'), [
                'code' => $rules,
                'name' => ['required', 'string', 'max:120'],
                'notes' => ['nullable', 'string', 'max:500'],
            ])->validate();

            $item->fill($data)->save();
            AuditLog::log('GARMENT_CATALOG_SAVED', 'Internal garment saved.', $tenant->id, 'GarmentCatalogItem', (string) $item->id);

            return $item;
        });
    }

    public function setArchived(User $actor, int $id, bool $archived): void
    {
        $tenant = $this->tenantFor($actor, 'service-bookings.update');
        DB::transaction(function () use ($tenant, $id, $archived): void {
            $item = GarmentCatalogItem::query()->where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($id);
            if (($item->archived_at !== null) !== $archived) {
                $item->update(['archived_at' => $archived ? now() : null]);
                AuditLog::log($archived ? 'GARMENT_CATALOG_ARCHIVED' : 'GARMENT_CATALOG_RESTORED', 'Internal garment availability changed.', $tenant->id, 'GarmentCatalogItem', (string) $item->id);
            }
        });
    }
}
