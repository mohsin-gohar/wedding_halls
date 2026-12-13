<?php

namespace App\Livewire;

use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use App\Models\CustomerEvent;
use App\Models\CustomerEventBudgetLine;
use App\Models\CustomerEventComparison;
use App\Models\CustomerEventTask;
use App\Models\CustomerEventVendor;
use App\Models\CustomerWedding;
use App\Models\ServiceBooking;
use App\Models\Tenant;
use App\Models\VendorCategory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Customer Event Workspace (Phase 4).
 *
 * A customer manages an entire wedding — Mehndi, Baraat, Walima, nikkah,
 * corporate or custom — with its own vendor shortlist, task list, budget and
 * linked bookings.
 *
 * Every read and write is scoped to the signed-in customer; a customer can
 * never open or mutate another customer's event.
 */
#[Layout('components.layouts.public', ['title' => 'My Event Workspace — Riwaj Grand'])]
class CustomerEventWorkspace extends Component
{
    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public ?string $selectedEventId = null;

    public bool $showEventModal = false;

    public bool $isEditingEvent = false;

    // Parent wedding form
    public ?string $selectedWeddingId = null;

    public ?string $eventWeddingId = null;

    public bool $showWeddingModal = false;

    public string $weddingName = '';

    public string $weddingDate = '';

    public string $weddingCity = '';

    public string $weddingVenue = '';

    public string $weddingGuestCount = '';

    public string $weddingBudget = '';

    public string $weddingNotes = '';

    // Event form
    public string $eventName = '';

    public string $eventType = 'WEDDING';

    public string $eventDate = '';

    public string $eventCity = '';

    public string $venueText = '';

    public string $guestCount = '';

    public string $estimatedBudget = '';

    public string $eventNotes = '';

    public string $eventStatus = 'PLANNING';

    // Task form
    public string $taskTitle = '';

    public string $taskDueDate = '';

    // Budget line form
    public string $budgetLineName = '';

    public string $budgetLineCategory = 'GENERAL';

    public string $budgetLinePlanned = '';

    public string $budgetLineActual = '';

    public string $budgetLineNotes = '';

    // Checklist template form
    public string $checklistTemplateName = '';

    // Saved vendor comparison form
    public string $comparisonName = '';

    public function mount(): void
    {
        $user = Auth::user();

        if (! $user || ! $user->isCustomer()) {
            abort(403, 'Unauthorized. The event workspace is available to customer accounts only.');
        }

        $this->eventDate = now()->addMonth()->toDateString();
    }

    // ── Data ──────────────────────────────────────────────────────

    public function getWeddingsProperty()
    {
        return CustomerWedding::query()
            ->where('user_id', Auth::id())
            ->withCount('events')
            ->orderBy('wedding_date')
            ->orderBy('name')
            ->get();
    }

    public function getSelectedWeddingProperty(): ?CustomerWedding
    {
        if (! $this->selectedWeddingId) {
            return null;
        }

        return CustomerWedding::query()
            ->where('id', $this->selectedWeddingId)
            ->where('user_id', Auth::id())
            ->first();
    }

    public function getWeddingProgressProperty(): array
    {
        $wedding = $this->selectedWedding;

        if (! $wedding) {
            return [];
        }

        return $wedding->progress();
    }

    public function getEventsProperty()
    {
        return CustomerEvent::query()
            ->where('user_id', Auth::id())
            ->withCount(['bookings', 'tasks', 'vendors'])
            ->orderByRaw("CASE status WHEN 'PLANNING' THEN 0 WHEN 'BOOKED' THEN 1 ELSE 2 END")
            ->orderByDesc('event_date')
            ->get();
    }

    public function getSelectedWeddingEventsProperty()
    {
        if (! $this->selectedWeddingId) {
            return collect();
        }

        return CustomerEvent::query()
            ->where('user_id', Auth::id())
            ->where('customer_wedding_id', $this->selectedWeddingId)
            ->withCount(['bookings', 'tasks', 'vendors'])
            ->orderBy('event_date')
            ->orderBy('name')
            ->get();
    }

    public function getSelectedEventProperty(): ?CustomerEvent
    {
        if (! $this->selectedEventId) {
            return null;
        }

        return $this->ownedEvent($this->selectedEventId);
    }

    public function getEventBookingsProperty()
    {
        $event = $this->ownedSelectedEvent();

        if (! $event) {
            return collect();
        }

        return ServiceBooking::query()
            ->where('customer_event_id', $event->id)
            ->where('customer_id', Auth::id())
            ->with(['tenant:id,name,slug', 'vendorCategory:id,name'])
            ->orderByDesc('created_at')
            ->get();
    }

    public function getEventTasksProperty()
    {
        $event = $this->ownedSelectedEvent();

        if (! $event) {
            return collect();
        }

        return CustomerEventTask::query()
            ->where('customer_event_id', $event->id)
            ->orderBy('sort')
            ->orderBy('due_date')
            ->get();
    }

    public function getEventVendorsProperty()
    {
        $event = $this->ownedSelectedEvent();

        if (! $event) {
            return collect();
        }

        return CustomerEventVendor::query()
            ->where('customer_event_id', $event->id)
            ->with(['tenant:id,name,slug,vendor_category_id', 'booking:id,booking_reference,quoted_amount,status'])
            ->get();
    }

    public function getEventBudgetLinesProperty()
    {
        $event = $this->ownedSelectedEvent();

        if (! $event) {
            return collect();
        }

        return $event->budgetLines()->orderBy('sort')->orderBy('created_at')->get();
    }

    public function getSavedComparisonsProperty()
    {
        $event = $this->ownedSelectedEvent();

        if (! $event) {
            return collect();
        }

        return $event->savedComparisons()->orderBy('name')->get()->map(function (CustomerEventComparison $comparison) {
            $ids = collect((array) ($comparison->tenant_ids ?? []))
                ->filter(fn ($id): bool => is_string($id) || is_int($id))
                ->map(fn ($id): string => (string) $id)
                ->unique()
                ->values()
                ->all();

            $validIds = $ids === []
                ? []
                : Tenant::query()->marketplaceVisible()->whereIn('id', $ids)->pluck('id')->map(fn ($id): string => (string) $id)->all();

            // Keep saved data intact; render only currently valid, public vendors.
            $comparison->setAttribute('tenant_ids', array_values(array_intersect($ids, $validIds)));

            return $comparison;
        })->filter(fn (CustomerEventComparison $comparison): bool => count($comparison->tenant_ids) > 0)->values();
    }

    public function getChecklistTemplatesProperty()
    {
        return ChecklistTemplate::query()
            ->where('user_id', Auth::id())
            ->with('items')
            ->orderBy('name')
            ->get();
    }

    public function getEventProgressProperty(): array
    {
        $event = $this->ownedSelectedEvent();

        if (! $event) {
            return [];
        }

        return $event->progress();
    }

    public function getEventBudgetProperty(): array
    {
        $bookings = $this->eventBookings;

        $quoted = (float) $bookings->sum('quoted_amount');
        $paid = (float) $bookings->sum('paid_amount');
        $event = $this->ownedSelectedEvent();
        $linePlanned = (float) $this->eventBudgetLines->sum('planned_amount');
        $lineActual = (float) $this->eventBudgetLines->sum('actual_amount');

        return [
            'quoted' => $quoted,
            'paid' => $paid,
            'outstanding' => max(0, $quoted - $paid),
            'booking_count' => $bookings->count(),
            'task_total' => $this->eventTasks->count(),
            'task_done' => $this->eventTasks->where('status', 'DONE')->count(),
            'task_percent' => $this->eventTasks->count() > 0
                ? (int) round($this->eventTasks->where('status', 'DONE')->count() / $this->eventTasks->count() * 100)
                : 0,
            'line_planned' => round($linePlanned, 2),
            'line_actual' => round($lineActual, 2),
            'line_variance' => round($linePlanned - $lineActual, 2),
            'estimated_budget' => (float) ($event?->estimated_budget ?? 0),
            'progress' => $event?->progress() ?? [],
        ];
    }

    /** The signed-in customer's service bookings not yet linked to any event. */
    public function getUnlinkedBookingsProperty()
    {
        return ServiceBooking::query()
            ->where('customer_id', Auth::id())
            ->whereNull('customer_event_id')
            ->with(['tenant:id,name', 'vendorCategory:id,name'])
            ->orderByDesc('created_at')
            ->get();
    }

    public function getMarketplaceVendorsProperty()
    {
        // Approved, visible and unlocked vendors the customer can shortlist,
        // excluding those already attached to this (owned) event.
        $event = $this->ownedSelectedEvent();
        $attached = $event
            ? CustomerEventVendor::query()->where('customer_event_id', $event->id)->pluck('tenant_id')->all()
            : [];

        return Tenant::query()
            ->marketplaceVisible()
            ->whereNotIn('id', $attached)
            ->with('vendorCategory:id,name,slug')
            ->orderBy('name')
            ->limit(40)
            ->get();
    }

    public function getCategoriesProperty()
    {
        return VendorCategory::query()->where('is_active', true)->orderBy('sort')->get(['id', 'name', 'slug']);
    }

    // ── Parent wedding + function actions ─────────────────────────

    public function selectWedding(string $weddingId): void
    {
        $wedding = CustomerWedding::query()
            ->where('id', $weddingId)
            ->where('user_id', Auth::id())
            ->first();

        if (! $wedding) {
            abort(404, 'Wedding not found.');
        }

        $this->selectedWeddingId = $wedding->id;
        $this->selectedEventId = null;
        $this->errorMessage = null;
    }

    public function clearWedding(): void
    {
        $this->selectedWeddingId = null;
        $this->selectedEventId = null;
    }

    public function openCreateWeddingModal(): void
    {
        $this->reset(['weddingName', 'weddingCity', 'weddingVenue', 'weddingGuestCount', 'weddingBudget', 'weddingNotes']);
        $this->weddingDate = now()->addMonths(3)->toDateString();
        $this->showWeddingModal = true;
        $this->errorMessage = null;
    }

    public function closeWeddingModal(): void
    {
        $this->showWeddingModal = false;
    }

    public function saveWedding(): void
    {
        $this->validate([
            'weddingName' => ['required', 'string', 'max:150'],
            'weddingDate' => ['nullable', 'date'],
            'weddingCity' => ['nullable', 'string', 'max:80'],
            'weddingVenue' => ['nullable', 'string', 'max:200'],
            'weddingGuestCount' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'weddingBudget' => ['nullable', 'numeric', 'min:0'],
            'weddingNotes' => ['nullable', 'string', 'max:2000'],
        ]);

        $wedding = CustomerWedding::create([
            'user_id' => Auth::id(),
            'name' => trim($this->weddingName),
            'wedding_date' => $this->weddingDate ?: null,
            'city' => $this->weddingCity ?: null,
            'venue_text' => $this->weddingVenue ?: null,
            'guest_count' => $this->weddingGuestCount !== '' ? (int) $this->weddingGuestCount : null,
            'total_budget' => $this->weddingBudget !== '' ? round((float) $this->weddingBudget, 2) : null,
            'notes' => $this->weddingNotes ?: null,
            'status' => 'PLANNING',
        ]);

        $this->selectedWeddingId = $wedding->id;
        $this->showWeddingModal = false;
        $this->feedbackMessage = 'Wedding created. Now add each function (Mehndi, Baraat, Walima, Nikkah, …).';
    }

    public function assignEventToWedding(string $eventId, ?string $weddingId): void
    {
        $event = $this->ownedEvent($eventId);

        if (! $event) {
            abort(404, 'Event not found.');
        }

        if ($weddingId !== null && $weddingId !== '') {
            $wedding = CustomerWedding::query()
                ->where('id', $weddingId)
                ->where('user_id', Auth::id())
                ->first();

            if (! $wedding) {
                abort(404, 'Wedding not found.');
            }

            $weddingId = $wedding->id;
        } else {
            $weddingId = null;
        }

        $event->update(['customer_wedding_id' => $weddingId]);
        $this->feedbackMessage = 'Function assignment updated.';
    }

    // ── Event actions ─────────────────────────────────────────────

    public function selectEvent(string $eventId): void
    {
        if (! $this->ownedEvent($eventId)) {
            abort(404, 'Event not found.');
        }

        $this->selectedEventId = $eventId;
        $this->errorMessage = null;
    }

    public function openCreateEventModal(): void
    {
        $this->reset(['eventName', 'eventCity', 'venueText', 'guestCount', 'estimatedBudget', 'eventNotes']);
        $this->eventType = 'WEDDING';
        $this->eventStatus = 'PLANNING';
        $this->eventDate = now()->addMonth()->toDateString();
        $this->eventWeddingId = $this->selectedWeddingId;
        $this->isEditingEvent = false;
        $this->showEventModal = true;
        $this->errorMessage = null;
    }

    public function openEditEventModal(string $eventId): void
    {
        $event = $this->ownedEvent($eventId);

        if (! $event) {
            abort(404, 'Event not found.');
        }

        $this->eventName = (string) $event->name;
        $this->eventType = (string) $event->event_type;
        $this->eventDate = $event->event_date?->toDateString() ?? '';
        $this->eventCity = (string) ($event->city ?? '');
        $this->venueText = (string) ($event->venue_text ?? '');
        $this->guestCount = (string) ($event->guest_count ?? '');
        $this->estimatedBudget = (string) ($event->estimated_budget ?? '');
        $this->eventNotes = (string) ($event->notes ?? '');
        $this->eventStatus = (string) $event->status;
        $this->eventWeddingId = $event->customer_wedding_id;

        $this->selectedEventId = $eventId;
        $this->isEditingEvent = true;
        $this->showEventModal = true;
        $this->errorMessage = null;
    }

    public function closeEventModal(): void
    {
        $this->showEventModal = false;
        $this->isEditingEvent = false;
    }

    public function saveEvent(): void
    {
        $this->validate([
            'eventName' => ['required', 'string', 'max:150'],
            'eventType' => ['required', 'in:'.implode(',', CustomerEvent::EVENT_TYPES)],
            'eventDate' => ['nullable', 'date'],
            'eventCity' => ['nullable', 'string', 'max:80'],
            'venueText' => ['nullable', 'string', 'max:200'],
            'guestCount' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'estimatedBudget' => ['nullable', 'numeric', 'min:0'],
            'eventNotes' => ['nullable', 'string', 'max:2000'],
            'eventStatus' => ['required', 'in:'.implode(',', CustomerEvent::STATUSES)],
            'eventWeddingId' => ['nullable', 'uuid'],
        ]);

        if ($this->eventWeddingId) {
            $weddingExists = CustomerWedding::query()
                ->where('id', $this->eventWeddingId)
                ->where('user_id', Auth::id())
                ->exists();

            if (! $weddingExists) {
                abort(404, 'Wedding not found.');
            }
        }

        $payload = [
            'customer_wedding_id' => $this->eventWeddingId ?: null,
            'name' => trim($this->eventName),
            'event_type' => $this->eventType,
            'event_date' => $this->eventDate ?: null,
            'city' => $this->eventCity ?: null,
            'venue_text' => $this->venueText ?: null,
            'guest_count' => $this->guestCount !== '' ? (int) $this->guestCount : null,
            'estimated_budget' => $this->estimatedBudget !== '' ? round((float) $this->estimatedBudget, 2) : null,
            'notes' => $this->eventNotes ?: null,
            'status' => $this->eventStatus,
        ];

        if ($this->isEditingEvent) {
            $event = $this->ownedEvent((string) $this->selectedEventId);

            if (! $event) {
                abort(404, 'Event not found.');
            }

            $event->update($payload);
            $this->feedbackMessage = 'Event updated successfully.';
        } else {
            $event = CustomerEvent::create(array_merge($payload, ['user_id' => Auth::id()]));
            $this->selectedEventId = $event->id;
            $this->feedbackMessage = 'Event created — start adding vendors and tasks.';
        }

        $this->closeEventModal();
    }

    public function deleteEvent(string $eventId): void
    {
        $event = $this->ownedEvent($eventId);

        if (! $event) {
            abort(404, 'Event not found.');
        }

        DB::transaction(function () use ($event) {
            // Detach linked bookings rather than deleting them.
            ServiceBooking::query()
                ->where('customer_event_id', $event->id)
                ->update(['customer_event_id' => null]);

            CustomerEventTask::query()->where('customer_event_id', $event->id)->delete();
            CustomerEventVendor::query()->where('customer_event_id', $event->id)->delete();
            CustomerEventBudgetLine::query()->where('customer_event_id', $event->id)->delete();
            CustomerEventComparison::query()->where('customer_event_id', $event->id)->delete();
            $event->delete();
        });

        if ($this->selectedEventId === $eventId) {
            $this->selectedEventId = null;
        }

        $this->feedbackMessage = 'Event removed.';
    }

    // ── Task actions ──────────────────────────────────────────────

    public function addTask(): void
    {
        $event = $this->currentEvent();

        $this->validate([
            'taskTitle' => ['required', 'string', 'max:200'],
            'taskDueDate' => ['nullable', 'date'],
        ]);

        $sort = (int) CustomerEventTask::query()->where('customer_event_id', $event->id)->max('sort');

        CustomerEventTask::create([
            'customer_event_id' => $event->id,
            'title' => trim($this->taskTitle),
            'due_date' => $this->taskDueDate ?: null,
            'status' => 'PENDING',
            'sort' => $sort + 1,
        ]);

        $this->reset(['taskTitle', 'taskDueDate']);
        $this->feedbackMessage = 'Task added to the checklist.';
    }

    public function toggleTask(string $taskId): void
    {
        $event = $this->currentEvent();

        $task = CustomerEventTask::query()
            ->where('customer_event_id', $event->id)
            ->where('id', $taskId)
            ->first();

        if (! $task) {
            abort(404, 'Task not found.');
        }

        $task->update(['status' => $task->status === 'DONE' ? 'PENDING' : 'DONE']);

        $this->feedbackMessage = $task->status === 'DONE' ? 'Task completed.' : 'Task reopened.';
    }

    public function deleteTask(string $taskId): void
    {
        $event = $this->currentEvent();

        CustomerEventTask::query()
            ->where('customer_event_id', $event->id)
            ->where('id', $taskId)
            ->delete();

        $this->feedbackMessage = 'Task removed.';
    }

    // ── Vendor shortlist ──────────────────────────────────────────

    public function attachVendor(string $tenantId): void
    {
        $event = $this->currentEvent();

        $vendorName = DB::transaction(function () use ($tenantId, $event): ?string {
            $tenant = Tenant::query()
                ->marketplaceVisible()
                ->whereKey($tenantId)
                ->lockForUpdate()
                ->first();

            if (! $tenant || ! $tenant->canAcceptBookings()) {
                return null;
            }

            // Never downgrade an existing BOOKED/REQUESTED row when a
            // duplicate or replayed shortlist action is submitted.
            CustomerEventVendor::firstOrCreate(
                [
                    'customer_event_id' => $event->id,
                    'tenant_id' => $tenant->id,
                ],
                [
                    'status' => 'SHORTLISTED',
                    'service_booking_id' => null,
                ]
            );

            return $tenant->name;
        });

        if ($vendorName === null) {
            $this->errorMessage = 'That vendor is not available for shortlisting.';

            return;
        }

        $this->feedbackMessage = $vendorName.' added to the shortlist.';
    }

    public function detachVendor(string $vendorRowId): void
    {
        $event = $this->currentEvent();

        $row = CustomerEventVendor::query()
            ->where('customer_event_id', $event->id)
            ->where('id', $vendorRowId)
            ->first();

        if (! $row) {
            abort(404, 'Vendor entry not found.');
        }

        $row->delete();

        $this->feedbackMessage = 'Vendor removed from the shortlist.';
    }

    public function updateVendorStatus(string $vendorRowId, string $status): void
    {
        $event = $this->currentEvent();

        // BOOKED is derived only from a real linked booking. It must never
        // be set manually from a client-controlled Livewire payload.
        $manualStatuses = ['SHORTLISTED', 'REQUESTED', 'DROPPED'];
        if (! in_array($status, $manualStatuses, true)) {
            $this->errorMessage = 'Invalid vendor status. Booking status is updated automatically.';

            return;
        }

        $row = CustomerEventVendor::query()
            ->where('customer_event_id', $event->id)
            ->where('id', $vendorRowId)
            ->first();

        if (! $row) {
            abort(404, 'Vendor entry not found.');
        }

        $row->update(['status' => $status]);

        $this->feedbackMessage = 'Vendor status updated.';
    }

    // ── Function budget line items (planned vs actual) ────────────

    public function addBudgetLine(): void
    {
        $event = $this->currentEvent();

        $this->validate([
            'budgetLineName' => ['required', 'string', 'max:150'],
            'budgetLineCategory' => ['required', 'string', 'max:80'],
            'budgetLinePlanned' => ['nullable', 'numeric', 'min:0'],
            'budgetLineActual' => ['nullable', 'numeric', 'min:0'],
            'budgetLineNotes' => ['nullable', 'string', 'max:2000'],
        ]);

        $sort = (int) CustomerEventBudgetLine::query()->where('customer_event_id', $event->id)->max('sort');

        CustomerEventBudgetLine::create([
            'customer_event_id' => $event->id,
            'name' => trim($this->budgetLineName),
            'category' => trim($this->budgetLineCategory) ?: 'GENERAL',
            'planned_amount' => $this->budgetLinePlanned !== '' ? round((float) $this->budgetLinePlanned, 2) : 0,
            'actual_amount' => $this->budgetLineActual !== '' ? round((float) $this->budgetLineActual, 2) : 0,
            'notes' => $this->budgetLineNotes ?: null,
            'sort' => $sort + 1,
        ]);

        $this->reset(['budgetLineName', 'budgetLinePlanned', 'budgetLineActual', 'budgetLineNotes']);
        $this->budgetLineCategory = 'GENERAL';
        $this->feedbackMessage = 'Budget line added.';
    }

    public function updateBudgetLine(string $lineId, string $field, string $value): void
    {
        $event = $this->currentEvent();

        $allowed = ['name', 'category', 'planned_amount', 'actual_amount', 'notes'];
        if (! in_array($field, $allowed, true)) {
            abort(422, 'Invalid budget field.');
        }

        $line = CustomerEventBudgetLine::query()
            ->where('customer_event_id', $event->id)
            ->where('id', $lineId)
            ->first();

        if (! $line) {
            abort(404, 'Budget line not found.');
        }

        if (in_array($field, ['planned_amount', 'actual_amount'], true)) {
            if (! is_numeric($value) || (float) $value < 0) {
                $this->errorMessage = 'Amounts must be zero or more.';

                return;
            }

            $value = (string) round((float) $value, 2);
        }

        if ($field === 'name' && trim($value) === '') {
            $this->errorMessage = 'Budget line name cannot be empty.';

            return;
        }

        $line->update([$field => $value]);
        $this->feedbackMessage = 'Budget line updated.';
    }

    public function deleteBudgetLine(string $lineId): void
    {
        $event = $this->currentEvent();

        CustomerEventBudgetLine::query()
            ->where('customer_event_id', $event->id)
            ->where('id', $lineId)
            ->delete();

        $this->feedbackMessage = 'Budget line removed.';
    }

    // ── Checklist templates ───────────────────────────────────────

    public function saveChecklistTemplate(): void
    {
        $event = $this->currentEvent();

        $this->validate([
            'checklistTemplateName' => ['required', 'string', 'max:150'],
        ]);

        $name = trim($this->checklistTemplateName);
        $existing = ChecklistTemplate::query()
            ->where('user_id', Auth::id())
            ->where('name', $name)
            ->first();

        if ($existing) {
            $this->errorMessage = 'You already have a checklist template with that name.';

            return;
        }

        $template = ChecklistTemplate::create([
            'user_id' => Auth::id(),
            'name' => $name,
            'event_type' => $event->event_type,
            'description' => 'Saved from '.$event->name,
        ]);

        $sort = 0;
        $eventDate = $event->event_date;

        foreach ($event->tasks()->get() as $task) {
            $dueOffset = null;
            if ($task->due_date && $eventDate) {
                $dueOffset = $eventDate->diffInDays($task->due_date, false);
            }

            ChecklistTemplateItem::create([
                'checklist_template_id' => $template->id,
                'title' => $task->title,
                'due_offset_days' => $dueOffset,
                'sort' => $sort++,
            ]);
        }

        $this->checklistTemplateName = '';
        $this->feedbackMessage = 'Checklist template saved.';
    }

    public function applyChecklistTemplate(string $templateId): void
    {
        $event = $this->currentEvent();

        $template = ChecklistTemplate::query()
            ->where('id', $templateId)
            ->where(function ($query): void {
                $query->where('user_id', Auth::id())->orWhereNull('user_id');
            })
            ->with('items')
            ->first();

        if (! $template) {
            abort(404, 'Checklist template not found.');
        }

        $sort = (int) CustomerEventTask::query()->where('customer_event_id', $event->id)->max('sort');
        $baseDate = $event->event_date ? $event->event_date->copy() : now()->startOfDay();

        foreach ($template->items as $item) {
            CustomerEventTask::create([
                'customer_event_id' => $event->id,
                'title' => $item->title,
                'due_date' => $item->due_offset_days === null
                    ? null
                    : $baseDate->copy()->addDays((int) $item->due_offset_days)->toDateString(),
                'status' => 'PENDING',
                'sort' => $sort + 1,
            ]);
            $sort++;
        }

        $this->feedbackMessage = 'Checklist template applied.';
    }

    public function deleteChecklistTemplate(string $templateId): void
    {
        ChecklistTemplate::query()
            ->where('id', $templateId)
            ->where('user_id', Auth::id())
            ->delete();

        $this->feedbackMessage = 'Checklist template removed.';
    }

    // ── Function-level saved vendor comparisons ───────────────────

    public function saveVendorComparison(): void
    {
        $event = $this->currentEvent();

        $this->validate([
            'comparisonName' => ['required', 'string', 'max:150'],
        ]);

        $tenantIds = CustomerEventVendor::query()
            ->where('customer_event_id', $event->id)
            ->where('status', '!=', 'DROPPED')
            ->orderBy('created_at')
            ->pluck('tenant_id')
            ->take(4)
            ->values()
            ->all();

        if ($tenantIds === []) {
            $this->errorMessage = 'Shortlist at least one vendor before saving a comparison.';

            return;
        }

        CustomerEventComparison::updateOrCreate(
            ['customer_event_id' => $event->id, 'name' => trim($this->comparisonName)],
            ['tenant_ids' => $tenantIds]
        );

        $this->comparisonName = '';
        $this->feedbackMessage = 'Vendor comparison saved for this function.';
    }

    public function deleteSavedComparison(string $comparisonId): void
    {
        $event = $this->currentEvent();

        CustomerEventComparison::query()
            ->where('customer_event_id', $event->id)
            ->where('id', $comparisonId)
            ->delete();

        $this->feedbackMessage = 'Saved comparison removed.';
    }

    public function comparisonUrl(array $tenantIds): string
    {
        return route('public.vendors.compare', ['ids' => implode(',', $tenantIds)]);
    }

    // ── Booking links ─────────────────────────────────────────────

    public function linkBooking(string $bookingId): void
    {
        $event = $this->currentEvent();

        $bookingReference = DB::transaction(function () use ($bookingId, $event): string {
            $lockedBooking = ServiceBooking::query()
                ->whereKey($bookingId)
                ->where('customer_id', Auth::id())
                ->lockForUpdate()
                ->first();

            if (! $lockedBooking) {
                abort(404, 'Booking not found.');
            }

            if ($lockedBooking->customer_event_id && $lockedBooking->customer_event_id !== $event->id) {
                $this->errorMessage = 'This booking is already linked to another event. Unlink it there first.';

                return '';
            }

            $lockedBooking->update(['customer_event_id' => $event->id]);

            // Keep the shortlist and booking reference in sync atomically.
            CustomerEventVendor::query()
                ->where('customer_event_id', $event->id)
                ->where('tenant_id', $lockedBooking->tenant_id)
                ->update([
                    'status' => 'BOOKED',
                    'service_booking_id' => $lockedBooking->id,
                ]);

            return $lockedBooking->booking_reference;
        });

        if ($bookingReference === '') {
            return;
        }

        $this->feedbackMessage = 'Booking '.$bookingReference.' linked to this event.';
    }

    public function unlinkBooking(string $bookingId): void
    {
        $event = $this->currentEvent();

        $booking = ServiceBooking::query()
            ->where('id', $bookingId)
            ->where('customer_id', Auth::id())
            ->where('customer_event_id', $event->id)
            ->first();

        if (! $booking) {
            abort(404, 'Booking not found.');
        }

        DB::transaction(function () use ($booking, $event): void {
            $lockedBooking = ServiceBooking::query()
                ->whereKey($booking->id)
                ->where('customer_id', Auth::id())
                ->where('customer_event_id', $event->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedBooking) {
                abort(404, 'Booking not found.');
            }

            $lockedBooking->update(['customer_event_id' => null]);

            // A vendor may have multiple bookings for the same event. Only
            // clear this exact booking reference and restore SHORTLISTED
            // when no other booking remains linked to that vendor row.
            $replacementBooking = ServiceBooking::query()
                ->where('customer_id', Auth::id())
                ->where('customer_event_id', $event->id)
                ->where('tenant_id', $lockedBooking->tenant_id)
                ->orderByDesc('created_at')
                ->first(['id']);

            CustomerEventVendor::query()
                ->where('customer_event_id', $event->id)
                ->where('service_booking_id', $lockedBooking->id)
                ->update([
                    'service_booking_id' => $replacementBooking?->id,
                    'status' => $replacementBooking ? 'BOOKED' : 'SHORTLISTED',
                ]);
        });

        $this->feedbackMessage = 'Booking unlinked from this event.';
    }

    // ── Internals ─────────────────────────────────────────────────

    private function currentEvent(): CustomerEvent
    {
        if (! $this->selectedEventId) {
            abort(400, 'Select an event first.');
        }

        $event = $this->ownedEvent($this->selectedEventId);

        if (! $event) {
            abort(404, 'Event not found.');
        }

        return $event;
    }

    private function ownedEvent(string $eventId): ?CustomerEvent
    {
        return CustomerEvent::query()
            ->where('id', $eventId)
            ->where('user_id', Auth::id())
            ->first();
    }

    /** Ownership resolver for computed properties: no data leaks on a tampered id. */
    private function ownedSelectedEvent(): ?CustomerEvent
    {
        if (! $this->selectedEventId) {
            return null;
        }

        return $this->ownedEvent($this->selectedEventId);
    }

    public function render()
    {
        return view('livewire.customer-event-workspace')
            ->layout('components.layouts.public', [
                'title' => 'My Event Workspace — Riwaj Grand',
            ]);
    }
}
