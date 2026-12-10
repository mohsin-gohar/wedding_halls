<?php

namespace App\Livewire;

use App\Models\Tenant;
use App\Models\VendorCategory;
use App\Services\RFQService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Customer-facing multi-vendor quotation request: one RFQ targeted at many
 * eligible vendors, each of whom quotes privately. Backend targeting, locks
 * and single-award guarantees live in RFQService.
 */
#[Layout('components.layouts.public', ['title' => 'Request Quotes from Multiple Vendors — Riwaj Grand'])]
class MultiVendorRfq extends Component
{
    public string $categoryId = '';

    public string $city = 'All';

    /** @var array<int, string> */
    public array $selectedVendorIds = [];

    public string $title = '';

    public string $eventDate = '';

    public string $guestCount = '';

    public string $budgetMin = '';

    public string $budgetMax = '';

    public string $requirements = '';

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $user = Auth::user();

        if (! $user || ! $user->isCustomer()) {
            abort(403, 'Only signed-in customers can request quotations.');
        }
    }

    public function updatingCategoryId(): void
    {
        $this->selectedVendorIds = [];
    }

    public function updatingCity(): void
    {
        $this->selectedVendorIds = [];
    }

    public function submit(): void
    {
        $user = Auth::user();
        abort_unless($user && $user->isCustomer(), 403);

        $this->feedbackMessage = null;
        $this->errorMessage = null;

        $this->validate([
            'categoryId' => 'required|integer|exists:vendor_categories,id',
            'selectedVendorIds' => 'required|array|min:1|max:10',
            'selectedVendorIds.*' => 'uuid|exists:tenants,id',
            'title' => 'required|string|min:3|max:150',
            'eventDate' => 'nullable|date|after_or_equal:today',
            'guestCount' => 'nullable|integer|min:1|max:100000',
            'budgetMin' => 'nullable|numeric|min:0',
            'budgetMax' => 'nullable|numeric|min:0|gte:budgetMin',
            'requirements' => 'nullable|string|max:2000',
        ]);

        try {
            app(RFQService::class)->createRFQ($user, (int) $this->categoryId, $this->title, [
                'event_date' => $this->eventDate ?: null,
                'city' => $this->city !== 'All' ? $this->city : null,
                'guest_count' => $this->guestCount !== '' ? (int) $this->guestCount : null,
                'budget_min' => $this->budgetMin !== '' ? (float) $this->budgetMin : null,
                'budget_max' => $this->budgetMax !== '' ? (float) $this->budgetMax : null,
                'requirements' => $this->requirements ?: null,
                'tenant_id' => $this->selectedVendorIds[0],
                'target_tenant_ids' => $this->selectedVendorIds,
            ]);

            $count = count($this->selectedVendorIds);
            $this->reset(['selectedVendorIds', 'title', 'eventDate', 'guestCount', 'budgetMin', 'budgetMax', 'requirements']);
            $this->feedbackMessage = "Quotation request sent to {$count} vendor(s). Each vendor quotes privately; you can compare offers in My Quotes & Services.";
        } catch (\InvalidArgumentException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    public function getVendorsProperty()
    {
        return Tenant::query()
            ->marketplaceVisible()
            ->with('vendorCategory')
            ->when($this->categoryId !== '', fn ($query) => $query->where('vendor_category_id', (int) $this->categoryId))
            ->when($this->city !== 'All', fn ($query) => $query->where('city', $this->city))
            ->orderByDesc('is_featured')
            ->orderByDesc('rating_avg')
            ->take(60)
            ->get();
    }

    public function getCategoriesProperty()
    {
        return VendorCategory::query()->active()->topLevel()->get();
    }

    public function getCitiesProperty()
    {
        return Tenant::query()
            ->marketplaceVisible()
            ->whereNotNull('city')
            ->distinct()
            ->orderBy('city')
            ->pluck('city');
    }

    public function render()
    {
        return view('livewire.multi-vendor-rfq', [
            'vendors' => $this->vendors,
            'categories' => $this->categories,
            'cities' => $this->cities,
        ]);
    }
}
