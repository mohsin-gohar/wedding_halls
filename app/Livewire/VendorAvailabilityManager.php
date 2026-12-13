<?php

namespace App\Livewire;

use App\Models\Tenant;
use App\Models\VendorAvailability;
use App\Services\VendorAvailabilityService;
use App\Support\PermissionMatrix;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Vendor availability manager: weekly open/closed rules plus date-specific
 * blocks. Tenant-scoped and permission-checked server-side.
 */
#[Layout('components.layouts.app', ['title' => 'Availability Manager — Vendor ERP'])]
class VendorAvailabilityManager extends Component
{
    public const DAYS = [0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'];

    /** @var array<int, bool> */
    public array $weekly = [0 => true, 1 => true, 2 => true, 3 => true, 4 => true, 5 => true, 6 => true];

    public string $blockDate = '';

    public string $blockNote = '';

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $user = Auth::user();

        if (! $user || ! $user->tenant_id || ! PermissionMatrix::userCan($user, 'availability.view')) {
            abort(403, 'Unauthorized. Availability is restricted to vendor staff.');
        }

        $this->loadWeekly();
    }

    public function saveWeekly(): void
    {
        $this->assertCanManage();

        $service = app(VendorAvailabilityService::class);
        $tenant = $this->tenant();

        foreach (self::DAYS as $day => $label) {
            $service->setWeeklyDay($tenant, (int) $day, (bool) ($this->weekly[$day] ?? true));
        }

        $this->feedbackMessage = 'Weekly availability saved.';
        $this->errorMessage = null;
    }

    public function block(): void
    {
        $this->assertCanManage();

        $this->validate([
            'blockDate' => 'required|date|after_or_equal:today',
            'blockNote' => 'nullable|string|max:200',
        ]);

        app(VendorAvailabilityService::class)->blockDate($this->tenant(), $this->blockDate, $this->blockNote ?: null);

        $this->feedbackMessage = 'Date blocked for new inquiries.';
        $this->errorMessage = null;
        $this->blockDate = '';
        $this->blockNote = '';
    }

    public function unblock(string $date): void
    {
        $this->assertCanManage();

        app(VendorAvailabilityService::class)->unblockDate($this->tenant(), $date);

        $this->feedbackMessage = 'Date override removed.';
        $this->errorMessage = null;
    }

    private function tenant(): Tenant
    {
        return Tenant::query()->findOrFail(Auth::user()->tenant_id);
    }

    private function assertCanManage(): void
    {
        abort_unless(PermissionMatrix::userCan(Auth::user(), 'availability.manage'), 403, 'Missing permission: availability.manage');
    }

    private function loadWeekly(): void
    {
        $rows = VendorAvailability::query()
            ->where('tenant_id', Auth::user()->tenant_id)
            ->whereNull('date')
            ->get();

        foreach (self::DAYS as $day => $label) {
            $dayRows = $rows->where('day_of_week', $day);
            // A single closed rule is authoritative (fail closed).
            $this->weekly[$day] = ! $dayRows->contains(fn ($row) => ! $row->is_available);
        }
    }

    public function render()
    {
        $blockedDates = VendorAvailability::query()
            ->where('tenant_id', Auth::user()->tenant_id)
            ->whereNotNull('date')
            ->where('is_available', false)
            ->orderBy('date')
            ->get();

        return view('livewire.vendor-availability-manager', [
            'days' => self::DAYS,
            'blockedDates' => $blockedDates,
        ]);
    }
}
