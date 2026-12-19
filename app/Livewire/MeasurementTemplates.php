<?php

namespace App\Livewire;

use App\Models\User;
use App\Services\GarmentCatalogService;
use App\Services\MeasurementTemplateService;
use App\Support\PermissionMatrix;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app', ['title' => 'Measurement Templates — Vendor ERP'])]
class MeasurementTemplates extends Component
{
    use WithPagination;

    public string $name = '';

    public string $unit = 'cm';

    public array $fields = [['label' => '', 'required' => true]];

    #[Locked]
    public bool $editing = false;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $baseVersion = null;

    #[Locked]
    public ?int $captureId = null;

    #[Locked]
    public ?int $captureVersion = null;

    public string $bookingReference = '';

    public string $garmentCode = '';

    public array $measurements = [];

    public string $feedback = '';

    public function mount(): void
    {
        app(MeasurementTemplateService::class)->tenantFor($this->actor());
    }

    public function startTemplate(): void
    {
        $this->authorizeWrite();
        $this->resetValidation();
        $this->reset('editingId', 'baseVersion', 'name', 'unit', 'fields', 'feedback', 'captureId', 'captureVersion', 'bookingReference', 'garmentCode', 'measurements');
        $this->editing = true;
    }

    public function editTemplate(int $id, MeasurementTemplateService $service): void
    {
        $this->startTemplate();
        $template = $service->templates($this->actor())->whereNull('archived_at')->with('currentVersion')->findOrFail($id);

        $version = $template->currentVersion;
        $this->editingId = $template->id;
        $this->baseVersion = $version->version;
        $this->name = $version->name;
        $this->unit = $version->unit;
        $this->fields = $version->fields;
    }

    public function addField(): void
    {
        $this->authorizeWrite();
        if ($this->editing && count($this->fields) < 20) {
            $this->fields[] = ['label' => '', 'required' => false];
        }
    }

    public function removeField(int $index): void
    {
        $this->authorizeWrite();
        if ($this->editing && count($this->fields) > 1) {
            unset($this->fields[$index]);
            $this->fields = array_values($this->fields);
            $this->resetValidation();
        }
    }

    public function publish(MeasurementTemplateService $service): void
    {
        $this->authorizeWrite();
        abort_unless($this->editing, 403);
        $version = $service->publish($this->actor(), $this->editingId, $this->name, $this->unit, $this->fields, $this->baseVersion);
        $this->reset('editing', 'editingId', 'baseVersion', 'name', 'unit', 'fields');
        $this->resetValidation();
        $this->resetPage();
        $this->feedback = 'Template version '.$version->version.' published.';
    }

    public function archive(int $id, MeasurementTemplateService $service): void
    {
        $service->setArchived($this->actor(), $id, true);
        $this->closeForm();
        $this->feedback = 'Template archived. Existing booking measurements are unchanged.';
    }

    public function restore(int $id, MeasurementTemplateService $service): void
    {
        $service->setArchived($this->actor(), $id, false);
        $this->feedback = 'Template restored.';
    }

    public function startCapture(int $id, MeasurementTemplateService $service): void
    {
        $service->bookings($this->actor());
        $template = $service->templates($this->actor())->whereNull('archived_at')->with('currentVersion')->findOrFail($id);
        $this->closeForm();
        $this->captureId = $template->id;
        $this->captureVersion = $template->currentVersion->version;
        $this->measurements = array_fill(0, count($template->currentVersion->fields), '');
        $this->feedback = '';
    }

    public function saveMeasurements(MeasurementTemplateService $service): void
    {
        abort_unless($this->captureId && $this->captureVersion, 403);
        $this->validate(['garmentCode' => ['nullable', 'string', 'max:32']]);
        $service->record($this->actor(), $this->captureId, $this->captureVersion, $this->bookingReference, $this->measurements, $this->garmentCode);
        $this->closeForm();
        $this->feedback = 'Measurements added to the booking’s Category Operations record.';
    }

    public function closeForm(): void
    {
        $this->resetValidation();
        $this->reset('editing', 'editingId', 'baseVersion', 'name', 'unit', 'fields', 'captureId', 'captureVersion', 'bookingReference', 'garmentCode', 'measurements');
    }

    public function render(MeasurementTemplateService $service): View
    {
        $actor = $this->actor();
        $templates = $service->templates($actor);
        $canWrite = PermissionMatrix::userCan($actor, 'service-bookings.update');
        $canCapture = $canWrite && ! $actor->isBranchScoped();
        $capture = $canCapture && $this->captureId
            ? (clone $templates)->findOrFail($this->captureId)->versions()->where('version', $this->captureVersion)->firstOrFail()
            : null;

        return view('livewire.measurement-templates', [
            'templates' => $templates->with('currentVersion')->latest('id')->paginate(24),
            'canWrite' => $canWrite,
            'canSeeCatalog' => ! $actor->isBranchScoped(),
            'canCapture' => $canCapture,
            'capture' => $capture,
            'bookingOptions' => $capture ? $service->bookings($actor)->latest()->limit(50)->get(['booking_reference', 'event_name']) : collect(),
            'garmentOptions' => $capture ? app(GarmentCatalogService::class)->items($actor)->whereNull('archived_at')->orderBy('name')->limit(50)->get(['name', 'code']) : collect(),
        ]);
    }

    private function authorizeWrite(): void
    {
        app(MeasurementTemplateService::class)->tenantFor($this->actor(), 'service-bookings.update');
    }

    private function actor(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
