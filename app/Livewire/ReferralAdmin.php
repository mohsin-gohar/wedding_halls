<?php

namespace App\Livewire;

use App\Models\LeadAttribution;
use App\Models\Referral;
use App\Models\ReferralConversion;
use App\Services\ReferralService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app', ['title' => 'Referral & Attribution Administration'])]
class ReferralAdmin extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = 'ALL';

    public string $campaign = '';

    public string $leadType = 'ALL';

    public string $conversionId = '';

    public string $rejectReason = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
    }

    private function assertAdmin(): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
    }

    public function markQualified(string $id): void
    {
        $this->assertAdmin();
        app(ReferralService::class)->markQualified($id, (int) auth()->id());
    }

    public function rejectConversion(string $id, ?string $reason = null): void
    {
        $this->assertAdmin();
        app(ReferralService::class)->rejectConversion($id, $reason ?: $this->rejectReason ?: null, (int) auth()->id());
        $this->rejectReason = '';
    }

    public function revokeReferral(string $id): void
    {
        $this->assertAdmin();
        $referral = Referral::query()->whereKey($id)->firstOrFail();
        app(ReferralService::class)->revoke($referral, (int) auth()->id());
    }

    public function reactivateReferral(string $id): void
    {
        $this->assertAdmin();
        $referral = Referral::query()->whereKey($id)->firstOrFail();
        app(ReferralService::class)->reactivate($referral, (int) auth()->id());
    }

    public function render()
    {
        $this->assertAdmin();

        $conversionQuery = ReferralConversion::query()
            ->with(['referral.owner:id,name,email', 'referredUser:id,name,email', 'referredTenant:id,name'])
            ->latest();

        if ($this->status !== 'ALL') {
            $conversionQuery->where('status', $this->status);
        }

        if (trim($this->search) !== '') {
            $search = '%'.trim($this->search).'%';
            $conversionQuery->where(function ($query) use ($search): void {
                $query->whereHas('referral', fn ($q) => $q->where('code', 'like', $search))
                    ->orWhereHas('referredUser', fn ($q) => $q->where('email', 'like', $search)->orWhere('name', 'like', $search))
                    ->orWhere('conversion_type', 'like', $search);
            });
        }

        $leadQuery = LeadAttribution::query()->with(['tenant:id,name'])->latest();
        if ($this->leadType !== 'ALL') {
            $leadQuery->where('lead_type', $this->leadType);
        }
        if (trim($this->campaign) !== '') {
            $campaign = '%'.trim($this->campaign).'%';
            $leadQuery->where(function ($query) use ($campaign): void {
                $query->where('utm_campaign', 'like', $campaign)
                    ->orWhere('utm_source', 'like', $campaign)
                    ->orWhere('utm_medium', 'like', $campaign)
                    ->orWhere('referral_code', 'like', $campaign);
            });
        }

        $campaignReport = LeadAttribution::query()
            ->select([
                'utm_source',
                'utm_medium',
                'utm_campaign',
                'referral_code',
                DB::raw('COUNT(*) as leads'),
                DB::raw('COUNT(DISTINCT COALESCE(user_id, lead_id)) as unique_leads'),
                DB::raw('COUNT(converted_at) as converted'),
            ])
            ->groupBy('utm_source', 'utm_medium', 'utm_campaign', 'referral_code')
            ->orderByDesc('leads')
            ->limit(50)
            ->get();

        $referralReport = ReferralConversion::query()
            ->join('referrals', 'referrals.id', '=', 'referral_conversions.referral_id')
            ->select([
                'referrals.code',
                DB::raw('COUNT(*) as conversions'),
                DB::raw("SUM(CASE WHEN referral_conversions.status = 'QUALIFIED' THEN 1 ELSE 0 END) as qualified"),
                DB::raw("SUM(CASE WHEN referral_conversions.status = 'REJECTED' THEN 1 ELSE 0 END) as rejected"),
            ])
            ->groupBy('referrals.id', 'referrals.code')
            ->orderByDesc('conversions')
            ->limit(50)
            ->get();

        return view('livewire.referral-admin', [
            'conversions' => $conversionQuery->paginate(25, ['*'], 'conversions_page'),
            'leads' => $leadQuery->paginate(25, ['*'], 'leads_page'),
            'campaignReport' => $campaignReport,
            'referralReport' => $referralReport,
            'leadTypes' => LeadAttribution::query()->distinct()->orderBy('lead_type')->pluck('lead_type'),
            'statuses' => ReferralConversion::query()->distinct()->pluck('status')->merge(['PENDING', 'QUALIFIED', 'REJECTED', 'REVERSED'])->unique()->values(),
            'referrals' => Referral::query()
                ->with('owner:id,name,email')
                ->withCount(['conversions'])
                ->latest()
                ->limit(100)
                ->get(),
            'rewardsEnabled' => (bool) config('referral.rewards_enabled', false),
        ]);
    }
}
