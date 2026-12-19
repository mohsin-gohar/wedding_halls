<?php

namespace App\Livewire;

use App\Models\ServiceBooking;
use App\Models\ServiceBookingOperationRecord;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CategoryWorkflowService;
use App\Services\PrintProofService;
use App\Support\CategoryWorkflows;
use App\Support\PermissionMatrix;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Category-specific operations board for vendor service bookings.
 * The stage list, labels and operational fields come from
 * App\Support\CategoryWorkflows for the signed-in vendor's category.
 */
#[Layout('components.layouts.app', ['title' => 'Category Operations — Vendor ERP'])]
class VendorCategoryOperations extends Component
{
    use WithFileUploads;

    public ?string $selectedBookingId = null;

    public string $stageInput = '';

    public string $assigneeInput = '';

    public string $scheduledInput = '';

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public string $recordTypeInput = '';

    public string $recordTitleInput = '';

    public string $recordStatusInput = 'open';

    public string $recordScheduledInput = '';

    public string $recordAssigneeInput = '';

    public string $recordNotesInput = '';

    /** @var array<string, string> */
    public array $recordMetaInput = [];

    public ?int $proofRecordId = null;

    public $proofFile = null;

    public function mount(): void
    {
        $user = Auth::user();

        if (! $user || ! $user->tenant_id || ! PermissionMatrix::userCan($user, 'service-bookings.view')) {
            abort(403, 'Unauthorized. Category operations are restricted to vendor staff.');
        }
    }

    public function openBooking(string $bookingId): void
    {
        $booking = $this->findBooking($bookingId);

        $this->selectedBookingId = (string) $booking->id;
        $this->stageInput = (string) ($booking->workflow_stage ?? '');
        $this->assigneeInput = $booking->assigned_user_id !== null ? (string) $booking->assigned_user_id : '';
        $this->scheduledInput = $booking->scheduled_at?->format('Y-m-d\TH:i') ?? '';
        $this->feedbackMessage = null;
        $this->errorMessage = null;
        $this->resetRecordForm();
        $this->reset('proofRecordId', 'proofFile');
        $this->resetValidation('proofFile');
    }

    public function selectProofRecord(int $recordId): void
    {
        app(PrintProofService::class)->recordQuery(Auth::user(), true)
            ->where('service_booking_id', $this->selectedBookingId)
            ->findOrFail($recordId);

        $this->resetValidation('proofFile');
        $this->reset('proofFile');
        $this->proofRecordId = $recordId;
    }

    public function uploadProof(): void
    {
        abort_unless($this->selectedBookingId && $this->proofRecordId, 404);
        $this->validate(['proofFile' => ['required', 'file', 'max:10240']]);
        abort_unless($this->proofFile instanceof UploadedFile, 422);

        $version = app(PrintProofService::class)->upload(
            Auth::user(), $this->selectedBookingId, $this->proofRecordId, $this->proofFile
        );
        $this->reset('proofRecordId', 'proofFile');
        $this->feedbackMessage = "Proof version {$version->version} uploaded.";
    }

    public function approveProof(int $recordId, string $versionId): void
    {
        abort_unless($this->selectedBookingId, 404);
        $this->resetValidation('proofFile');
        app(PrintProofService::class)->approve(Auth::user(), $this->selectedBookingId, $recordId, $versionId);
        $this->feedbackMessage = 'Proof approved.';
    }

    public function updateStage(): void
    {
        $this->run(function (CategoryWorkflowService $service, ServiceBooking $booking, User $actor): void {
            $service->transition($booking, $this->stageInput, $actor);
            $this->feedbackMessage = 'Workflow stage updated.';
        });
    }

    public function updateAssignee(): void
    {
        $this->run(function (CategoryWorkflowService $service, ServiceBooking $booking, User $actor): void {
            $service->assign($booking, $this->assigneeInput !== '' ? (int) $this->assigneeInput : null, $actor);
            $this->feedbackMessage = 'Assignment updated.';
        });
    }

    public function updateSchedule(): void
    {
        $this->run(function (CategoryWorkflowService $service, ServiceBooking $booking, User $actor): void {
            $service->schedule($booking, $this->scheduledInput ?: null, $actor);
            $this->feedbackMessage = 'Schedule updated.';
        });
    }

    public function addRecord(): void
    {
        $this->run(function (CategoryWorkflowService $service, ServiceBooking $booking, User $actor): void {
            $service->addRecord($booking, [
                'record_type' => $this->recordTypeInput,
                'title' => $this->recordTitleInput,
                'status' => $this->recordStatusInput,
                'scheduled_at' => $this->recordScheduledInput ?: null,
                'assigned_user_id' => $this->recordAssigneeInput !== '' ? (int) $this->recordAssigneeInput : null,
                'meta' => $this->recordMetaInput,
                'notes' => $this->recordNotesInput,
            ], $actor);
            $this->feedbackMessage = 'Operational record added.';
            $this->resetRecordForm();
        });
    }

    public function updateRecordStatus(int $recordId, string $status): void
    {
        $this->feedbackMessage = null;
        $this->errorMessage = null;

        if (! $this->selectedBookingId) {
            $this->errorMessage = 'Select a booking first.';

            return;
        }

        $record = ServiceBookingOperationRecord::query()
            ->where('tenant_id', Auth::user()->tenant_id)
            ->where('service_booking_id', $this->selectedBookingId)
            ->findOrFail($recordId);

        try {
            app(CategoryWorkflowService::class)->updateRecord($record, ['status' => $status], Auth::user());
            $this->feedbackMessage = 'Record status updated.';
        } catch (\InvalidArgumentException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    private function resetRecordForm(): void
    {
        $this->recordTypeInput = '';
        $this->recordTitleInput = '';
        $this->recordStatusInput = 'open';
        $this->recordScheduledInput = '';
        $this->recordAssigneeInput = '';
        $this->recordNotesInput = '';
        $this->recordMetaInput = [];
    }

    private function run(callable $action): void
    {
        $this->feedbackMessage = null;
        $this->errorMessage = null;

        if (! $this->selectedBookingId) {
            $this->errorMessage = 'Select a booking first.';

            return;
        }

        $booking = $this->findBooking($this->selectedBookingId);

        try {
            $action(app(CategoryWorkflowService::class), $booking, Auth::user());
        } catch (\InvalidArgumentException $exception) {
            $this->errorMessage = $exception->getMessage();
        }
    }

    private function findBooking(string $bookingId): ServiceBooking
    {
        // Tenant scoping: never trust a browser-supplied booking id.
        return ServiceBooking::query()
            ->where('tenant_id', Auth::user()->tenant_id)
            ->whereKey($bookingId)
            ->firstOrFail();
    }

    public function render()
    {
        $user = Auth::user();
        $tenant = Tenant::query()->with('vendorCategory')->findOrFail($user->tenant_id);
        $workflow = CategoryWorkflows::for($tenant->vendorCategory?->slug);

        $bookings = ServiceBooking::query()
            ->where('tenant_id', $tenant->id)
            ->with(['customer', 'assignedStaff'])
            ->latest()
            ->take(50)
            ->get();

        $staff = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', 'ACTIVE')
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        $selected = $this->selectedBookingId
            ? $bookings->firstWhere('id', $this->selectedBookingId)
            : null;

        $recordTypes = CategoryWorkflows::recordTypes($tenant->vendorCategory?->slug);

        $records = $selected
            ? ServiceBookingOperationRecord::query()
                ->where('tenant_id', $tenant->id)
                ->where('service_booking_id', $selected->id)
                ->with('assignee:id,name')
                ->with(['printProofVersions' => fn ($query) => $query->orderByDesc('version')])
                ->latest()
                ->get()
            : collect();

        return view('livewire.vendor-category-operations', [
            'tenant' => $tenant,
            'workflow' => $workflow,
            'bookings' => $bookings,
            'staff' => $staff,
            'selected' => $selected,
            'recordTypes' => $recordTypes,
            'records' => $records,
            'canViewProofs' => PrintProofService::canAccess($user),
            'canManageProofs' => PrintProofService::canAccess($user, true),
        ]);
    }
}
