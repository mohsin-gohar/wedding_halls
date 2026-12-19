<?php

namespace App\Livewire;

use App\Models\User;
use App\Services\GarmentCatalogService;
use App\Support\PermissionMatrix;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app', ['title' => 'Garment Catalog — Vendor ERP'])]
class VendorGarmentCatalog extends Component
{
    use WithPagination;

    #[Locked]
    public bool $editing = false;

    #[Locked]
    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public string $notes = '';

    public string $feedback = '';

    public function mount(GarmentCatalogService $service): void
    {
        $service->tenantFor($this->actor());
    }

    public function start(GarmentCatalogService $service, ?int $id = null): void
    {
        $service->tenantFor($this->actor(), 'service-bookings.update');
        $this->close();
        $this->reset('feedback');
        if ($id !== null) {
            $item = $service->items($this->actor())->whereNull('archived_at')->findOrFail($id);
            $this->editingId = $item->id;
            $this->code = $item->code;
            $this->name = $item->name;
            $this->notes = $item->notes ?? '';
        }
        $this->editing = true;
    }

    public function save(GarmentCatalogService $service): void
    {
        abort_unless($this->editing, 403);
        $service->save($this->actor(), $this->editingId, ['code' => $this->code, 'name' => $this->name, 'notes' => $this->notes]);
        $this->close();
        $this->resetPage();
        $this->feedback = 'Garment saved.';
    }

    public function changeArchive(int $id, bool $archived, GarmentCatalogService $service): void
    {
        $service->setArchived($this->actor(), $id, $archived);
        if ($this->editingId === $id) {
            $this->close();
        }
        $this->feedback = $archived ? 'Garment archived; past measurements are unchanged.' : 'Garment restored.';
    }

    public function close(): void
    {
        $this->reset('editing', 'editingId', 'code', 'name', 'notes');
        $this->resetValidation();
    }

    public function render(GarmentCatalogService $service): View
    {
        $actor = $this->actor();

        return view('livewire.vendor-garment-catalog', [
            'items' => $service->items($actor)->orderByRaw('archived_at is not null')->orderBy('name')->orderBy('id')->paginate(24),
            'canWrite' => PermissionMatrix::userCan($actor, 'service-bookings.update'),
        ]);
    }

    private function actor(): User
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
