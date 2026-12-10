<?php

namespace App\Livewire;

use App\Models\ServiceBooking;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CategoryWorkflowService;
use App\Support\CategoryWorkflows;
use App\Support\PermissionMatrix;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Category-specific operations board for vendor service bookings.
 * The stage list, labels and operational fields come from
 * App\Support\CategoryWorkflows for the signed-in vendor's category.
 */
#[Layout('components.layouts.app', ['title' => 'Category Operations — Vendor ERP'])]
class VendorCategoryOperations extends Component
{
    public ?string $selectedBookingId = null;

    public string $stageInput = '';

    public string $assigneeInput = '';

    public string $scheduledInput = '';

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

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

        return view('livewire.vendor-category-operations', [
            'tenant' => $tenant,
            'workflow' => $workflow,
            'bookings' => $bookings,
            'staff' => $staff,
            'selected' => $selected,
        ]);
    }
}
