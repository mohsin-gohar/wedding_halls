<?php

namespace App\Livewire;

use App\Models\AuditLog;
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

    public string $notesFor = '';

    public string $note = '';

    public string $rejectionReason = '';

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
        app(VendorRecruitmentService::class)->transition($id, $status, (int) auth()->id(), $reason, $this->note ?: null);
    }

    public function reject(string $id): void
    {
        $this->setStatus($id, 'REJECTED', $this->rejectionReason ?: null);
        $this->rejectionReason = '';
    }

    public function assignCategory(string $id, ?string $categoryId): void
    {
        $this->assertAdmin();

        $application = VendorRecruitmentApplication::query()->whereKey($id)->firstOrFail();
        $category = $categoryId ? VendorCategory::query()->whereKey((int) $categoryId)->where('is_active', true)->firstOrFail() : null;

        $checklist = (array) ($application->onboarding_checklist ?? []);
        $checklist['category_assigned'] = $category !== null;

        $total = count(VendorRecruitmentApplication::ONBOARDING_ITEMS);
        $application->update([
            'vendor_category_id' => $category?->id,
            'category_slug' => $category?->slug,
            'onboarding_checklist' => $checklist,
            'profile_completion' => (int) round(count(array_filter($checklist)) / max(1, $total) * 100),
        ]);
        AuditLog::log('VENDOR_RECRUITMENT_CATEGORY_ASSIGNED', "Vendor recruitment category assigned for [{$application->id}].", null, 'VendorRecruitmentApplication', (string) $application->id);
    }

    public function linkConvertedTenant(string $id, ?string $tenantId): void
    {
        $this->assertAdmin();
        $application = VendorRecruitmentApplication::query()->whereKey($id)->firstOrFail();
        $tenantId = trim((string) $tenantId) ?: null;
        if ($tenantId !== null) {
            Tenant::query()->whereKey($tenantId)->firstOrFail();
        }
        $application->update(['converted_tenant_id' => $tenantId]);
        AuditLog::log('VENDOR_RECRUITMENT_CONVERTED', "Vendor recruitment conversion linked for [{$application->id}].", $tenantId, 'VendorRecruitmentApplication', (string) $application->id);
    }

    public function addNote(string $id): void
    {
        $this->assertAdmin();
        if (trim($this->note) === '') {
            return;
        }
        app(VendorRecruitmentService::class)->addAdminNote($id, $this->note, (int) auth()->id());
        $this->note = '';
        $this->notesFor = '';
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
            'tenants' => Tenant::query()->orderBy('name')->limit(500)->get(['id', 'name']),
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
