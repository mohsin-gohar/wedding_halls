<?php

namespace App\Livewire;

use App\Models\Tenant;
use App\Models\VendorCategory;
use App\Models\VendorRecruitmentApplication;
use App\Services\VendorRecruitmentService;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app', ['title' => 'Vendor Recruitment Administration'])]
class VendorRecruitmentAdmin extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = 'ALL';

    /** @var array<string, string> */
    public array $noteDrafts = [];

    /** @var array<string, string> */
    public array $rejectionReasons = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
    }

    private function assertAdmin(): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
    }

    public function setStatus(string $id, string $status, ?string $reason = null): void
    {
        $this->assertAdmin();
        app(VendorRecruitmentService::class)->transition($id, $status, (int) auth()->id(), $reason);
        $this->resetValidation('rejectionReasons.'.$id);
    }

    public function reject(string $id): void
    {
        $data = $this->validate(['rejectionReasons.'.$id => ['required', 'string', 'max:1000']]);
        $this->setStatus($id, 'REJECTED', $data['rejectionReasons'][$id]);
        unset($this->rejectionReasons[$id]);
    }

    public function assignCategory(string $id, ?string $categoryId): void
    {
        $this->assertAdmin();

        app(VendorRecruitmentService::class)->assignCategory($id, $categoryId ? (int) $categoryId : null, (int) auth()->id());
    }

    public function linkConvertedTenant(string $id, ?string $tenantId): void
    {
        $this->assertAdmin();
        app(VendorRecruitmentService::class)->linkConvertedTenant($id, $tenantId, (int) auth()->id());
        $this->resetValidation('conversion.'.$id);
    }

    public function addNote(string $id): void
    {
        $this->assertAdmin();
        if (trim((string) ($this->noteDrafts[$id] ?? '')) === '') {
            return;
        }

        $data = $this->validate(['noteDrafts.'.$id => ['required', 'string', 'max:2000']]);
        app(VendorRecruitmentService::class)->addAdminNote($id, $data['noteDrafts'][$id], (int) auth()->id());
        unset($this->noteDrafts[$id]);
    }

    public function toggleOnboarding(string $id, string $key, bool $done): void
    {
        $this->assertAdmin();
        app(VendorRecruitmentService::class)->toggleOnboardingItem($id, $key, $done, (int) auth()->id());
    }

    public function render()
    {
        $this->assertAdmin();

        $query = VendorRecruitmentApplication::query()
            ->with(['vendorCategory:id,name', 'reviewedBy:id,name', 'convertedTenant:id,name'])
            ->latest();

        if ($this->status !== 'ALL') {
            $query->where('status', $this->status);
        }
        if (trim($this->search) !== '') {
            $search = '%'.trim($this->search).'%';
            $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', $search)
                    ->orWhere('business_name', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('phone', 'like', $search)
                    ->orWhere('city', 'like', $search);
            });
        }

        return view('livewire.vendor-recruitment-admin', [
            'applications' => $query->paginate(20),
            'statuses' => VendorRecruitmentApplication::STATUSES,
            'onboardingItems' => VendorRecruitmentApplication::ONBOARDING_ITEMS,
            'categories' => VendorCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'tenants' => Tenant::query()->where('is_active', true)->where('verification_status', Tenant::VERIFICATION_STATUS_APPROVED)
                ->orderBy('name')->limit(500)->get(['id', 'name']),
            'report' => [
                'total' => VendorRecruitmentApplication::count(),
                'pending' => VendorRecruitmentApplication::where('status', 'PENDING')->count(),
                'onboarding' => VendorRecruitmentApplication::where('status', 'ONBOARDING')->count(),
                'approved' => VendorRecruitmentApplication::where('status', 'APPROVED')->count(),
                'converted' => VendorRecruitmentApplication::whereNotNull('converted_tenant_id')->count(),
                'rejected' => VendorRecruitmentApplication::where('status', 'REJECTED')->count(),
            ],
        ]);
    }
}
