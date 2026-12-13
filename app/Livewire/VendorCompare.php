<?php

namespace App\Livewire;

use App\Models\Tenant;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Side-by-side vendor comparison. Only marketplace-visible vendors are ever
 * loaded (tenant isolation + public visibility), the list is bounded, and no
 * private vendor or customer data is exposed.
 */
#[Layout('components.layouts.public', ['title' => 'Compare Vendors — Riwaj Grand'])]
class VendorCompare extends Component
{
    public const MAX = 4;

    #[Url]
    public string $ids = '';

    /** @return array<int, string> */
    public function vendorIds(): array
    {
        $ids = collect(explode(',', $this->ids))
            ->map(fn ($id) => trim($id))
            ->filter(fn ($id) => $id !== '')
            ->unique()
            ->take(self::MAX)
            ->values()
            ->all();

        return $ids;
    }

    public function getVendorsProperty()
    {
        $ids = $this->vendorIds();

        if ($ids === []) {
            return collect();
        }

        return Tenant::query()
            ->marketplaceVisible()
            ->with(['vendorCategory', 'vendorServices' => fn ($query) => $query->where('is_active', true)])
            ->whereIn('id', $ids)
            ->get()
            // Preserve the requested order.
            ->sortBy(fn (Tenant $vendor) => array_search((string) $vendor->id, $ids, true))
            ->values();
    }

    public function render()
    {
        return view('livewire.vendor-compare', ['vendors' => $this->vendors]);
    }
}
