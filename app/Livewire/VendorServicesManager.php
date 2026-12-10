<?php

namespace App\Livewire;

use App\Models\VendorCategory;
use App\Models\VendorService;
use App\Support\PermissionMatrix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Vendor ERP — Service catalog manager (Phase 2).
 *
 * The vendor owner/manager maintains their own service catalog with
 * pricing_type + price_from/price_to + unit. Services power the public
 * marketplace profile and become bookables via the polymorphic engine.
 */
#[Layout('components.layouts.app', ['title' => 'Service Catalog — Vendor ERP'])]
class VendorServicesManager extends Component
{
    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public bool $showServiceModal = false;

    public bool $isEditing = false;

    public ?string $editingServiceId = null;

    public string $serviceName = '';

    public string $serviceDescription = '';

    public string $pricingType = 'FIXED';

    public ?float $priceFrom = null;

    public ?float $priceTo = null;

    public string $serviceUnit = 'per event';

    public ?int $vendorCategoryId = null;

    public array $categories = [];

    public array $services = [];

    public int $serviceCount = 0;

    public function mount(): void
    {
        $user = Auth::user();

        if (! $user || ! PermissionMatrix::userCan($user, 'services.view')) {
            abort(403, 'Unauthorized. Service catalog access is restricted to vendor staff.');
        }

        $this->categories = VendorCategory::query()->where('is_active', true)->orderBy('sort')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->all();

        $tenantId = Auth::user()->tenant_id;

        if (! $tenantId) {
            abort(403, 'Forbidden. You do not have an active vendor organization assigned.');
        }

        $this->services = VendorService::query()
            ->where('tenant_id', $tenantId)
            ->with('vendorCategory:id,name')
            ->orderByDesc('created_at')
            ->get(['id', 'tenant_id', 'vendor_category_id', 'name', 'description', 'pricing_type', 'price_from', 'price_to', 'unit', 'is_active'])
            ->map(fn ($s) => [
                'id' => $s->id,
                'tenant_id' => $s->tenant_id,
                'vendor_category_id' => $s->vendor_category_id,
                'name' => $s->name,
                'description' => $s->description,
                'pricing_type' => $s->pricing_type,
                'price_from' => $s->price_from,
                'price_to' => $s->price_to,
                'unit' => $s->unit,
                'is_active' => $s->is_active,
                'vendorCategory' => $s->vendorCategory,
            ])
            ->values()
            ->toArray();

        $this->serviceCount = VendorService::query()->where('tenant_id', $tenantId)->count();
    }

    public function hasPortalPermission(string $permission): bool
    {
        return PermissionMatrix::userCan(Auth::user(), $permission);
    }

    private function assertCan(string $permission): void
    {
        abort_unless($this->hasPortalPermission($permission), 403, 'Unauthorized. Missing permission: '.$permission);
    }

    public function openCreateModal(): void
    {
        $this->assertCan('services.manage');

        $this->isEditing = false;
        $this->editingServiceId = null;
        $this->serviceName = '';
        $this->serviceDescription = '';
        $this->pricingType = 'FIXED';
        $this->priceFrom = null;
        $this->priceTo = null;
        $this->serviceUnit = 'per event';
        $this->vendorCategoryId = null;
        $this->showServiceModal = true;
        $this->errorMessage = null;
    }

    public function openEditModal(string $serviceId): void
    {
        $this->assertCan('services.manage');

        $tenantId = Auth::user()->tenant_id;

        if (! $tenantId) {
            abort(403);
        }

        $service = VendorService::query()->where('tenant_id', $tenantId)->find($serviceId);

        if (! $service) {
            abort(404);
        }

        $this->isEditing = true;
        $this->editingServiceId = (string) $service->id;
        $this->serviceName = (string) $service->name;
        $this->serviceDescription = (string) ($service->description ?? '');
        $this->pricingType = (string) $service->pricing_type;
        $this->priceFrom = $service->price_from !== null ? (float) $service->price_from : null;
        $this->priceTo = $service->price_to !== null ? (float) $service->price_to : null;
        $this->serviceUnit = (string) ($service->unit ?? 'per event');
        $this->vendorCategoryId = $service->vendor_category_id !== null ? (int) $service->vendor_category_id : null;
        $this->showServiceModal = true;
        $this->errorMessage = null;
    }

    public function closeServiceModal(): void
    {
        $this->showServiceModal = false;
        $this->editingServiceId = null;
        $this->serviceName = '';
        $this->serviceDescription = '';
        $this->pricingType = 'FIXED';
        $this->priceFrom = null;
        $this->priceTo = null;
        $this->serviceUnit = 'per event';
        $this->vendorCategoryId = null;
    }

    public function saveService(): void
    {
        $this->assertCan('services.manage');

        $user = Auth::user();

        if (! $user) {
            abort(403);
        }

        $tenantId = $user->tenant_id;

        if (! $tenantId) {
            abort(403);
        }

        try {
            $this->validate([
                'serviceName' => ['required', 'string', 'min:3', 'max:150'],
                'serviceDescription' => ['nullable', 'string', 'max:2000'],
                'pricingType' => ['required', Rule::in(['FIXED', 'PER_HEAD', 'HOURLY', 'DAY', 'PROJECT', 'CONSULT'])],
                'priceFrom' => [function ($attribute, $value, $fail) {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $num = $value;
                    if (is_string($num)) {
                        $num = trim($num);
                        if ($num === '') {
                            return;
                        }
                    }
                    if (! is_numeric($num) || ! is_finite((float) $num)) {
                        $fail('The :attribute must be a finite number.');
                    }
                }],
                'priceTo' => [function ($attribute, $value, $fail) {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $num = $value;
                    if (is_string($num)) {
                        $num = trim($num);
                        if ($num === '') {
                            return;
                        }
                    }
                    if (! is_numeric($num) || ! is_finite((float) $num)) {
                        $fail('The :attribute must be a finite number.');
                    }
                }],
                'serviceUnit' => ['required', 'string', 'max:60'],
                'vendorCategoryId' => ['nullable', 'integer', Rule::exists('vendor_categories', 'id')->where('is_active', true)],
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        }

        $normalizedName = trim($this->serviceName);

        if ($normalizedName === '') {
            $this->addError('serviceName', 'Service name is required.');

            return;
        }

        if (! in_array($this->pricingType, ['FIXED', 'PER_HEAD', 'HOURLY', 'DAY', 'PROJECT', 'CONSULT'], true)) {
            $this->addError('pricingType', 'Invalid pricing type.');

            return;
        }

        $from = $this->priceFrom === null ? null : round((float) $this->priceFrom, 2);
        $to = $this->priceTo === null ? null : round((float) $this->priceTo, 2);

        if ($from !== null && ! is_finite($from)) {
            $this->addError('priceFrom', 'Price must be a finite number.');

            return;
        }

        if ($to !== null && ! is_finite($to)) {
            $this->addError('priceTo', 'Price must be a finite number.');

            return;
        }

        // The vendor_services price columns are DECIMAL(12,2).
        $maximumPrice = 9_999_999_999.99;
        if ($from !== null && $from > $maximumPrice) {
            $this->addError('priceFrom', 'Price exceeds the supported maximum.');

            return;
        }
        if ($to !== null && $to > $maximumPrice) {
            $this->addError('priceTo', 'Price exceeds the supported maximum.');

            return;
        }

        if ($from !== null && $to !== null && $to < $from - 0.009) {
            $this->addError('priceTo', 'End price cannot be lower than the start price.');

            return;
        }

        // PER_HEAD and HOURLY services are bookable only with a positive base
        // price; quote-first pricing types may omit a price until negotiation.
        if (in_array($this->pricingType, ['PER_HEAD', 'HOURLY'], true) && ($from ?? 0) <= 0) {
            $this->addError('priceFrom', 'A positive price is required for this pricing type.');

            return;
        }

        if ($from !== null && $from < 0) {
            $this->addError('priceFrom', 'Price cannot be negative.');

            return;
        }

        if ($to !== null && $to < 0) {
            $this->addError('priceTo', 'Price cannot be negative.');

            return;
        }

        $this->priceFrom = $from;
        $this->priceTo = $to;

        DB::transaction(function () use ($tenantId, $from, $to, $normalizedName) {
            if ($this->isEditing) {
                $service = VendorService::query()->where('tenant_id', $tenantId)->find($this->editingServiceId);

                if (! $service) {
                    abort(404);
                }

                $service->update([
                    'vendor_category_id' => $this->vendorCategoryId,
                    'name' => $normalizedName,
                    'description' => $this->serviceDescription ?: null,
                    'pricing_type' => $this->pricingType,
                    'price_from' => $from,
                    'price_to' => $to,
                    'unit' => $this->serviceUnit,
                ]);

                $this->feedbackMessage = 'Service updated successfully.';
            } else {
                VendorService::create([
                    'tenant_id' => $tenantId,
                    'vendor_category_id' => $this->vendorCategoryId,
                    'name' => $normalizedName,
                    'description' => $this->serviceDescription ?: null,
                    'pricing_type' => $this->pricingType,
                    'price_from' => $from,
                    'price_to' => $to,
                    'unit' => $this->serviceUnit,
                    'is_active' => true,
                ]);

                $this->feedbackMessage = 'Service created successfully.';
            }
        });

        $this->closeServiceModal();
    }

    public function toggleService(string $serviceId): void
    {
        $this->assertCan('services.manage');

        $tenantId = Auth::user()->tenant_id;

        if (! $tenantId) {
            abort(403);
        }

        $service = VendorService::query()->where('tenant_id', $tenantId)->find($serviceId);

        if (! $service) {
            abort(404);
        }

        $service->update(['is_active' => ! $service->is_active]);

        $this->feedbackMessage = $service->fresh()->is_active ? 'Service activated.' : 'Service deactivated.';
    }

    public function render()
    {
        return view('livewire.vendor-services-manager')
            ->layout('components.layouts.app', [
                'title' => 'Service Catalog — Vendor ERP',
            ]);
    }
}
