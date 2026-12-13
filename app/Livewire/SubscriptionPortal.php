<?php

namespace App\Livewire;

use App\Models\SubscriptionHistory;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Services\SubscriptionService;
use App\Support\PermissionMatrix;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Vendor subscription portal: current plan and expiry, CASH renewal request
 * (pending Super Admin verification), cancellation at period end and resume.
 * Access is the tenant owner or an explicit `subscription.manage` permission;
 * every action re-checks server-side.
 */
#[Layout('components.layouts.app', ['title' => 'Subscription Portal — Riwaj Grand'])]
class SubscriptionPortal extends Component
{
    public string $billingCycle = 'MONTHLY';

    public ?int $selectedPlanId = null;

    public string $transactionReference = '';

    public string $requestedEffectiveDate = '';

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public function mount(): void
    {
        $user = Auth::user();

        if (! $user || ! $user->tenant_id || ! $this->canManage($user)) {
            abort(403, 'Unauthorized. Subscription management is restricted to the vendor owner.');
        }
    }

    public function requestRenewal(): void
    {
        $user = Auth::user();
        abort_unless($user && $user->tenant_id && $this->canManage($user), 403);

        $this->validate([
            'selectedPlanId' => 'required|integer|exists:subscription_plans,id',
            'billingCycle' => 'required|in:WEEKLY,MONTHLY,YEARLY',
            'transactionReference' => 'nullable|string|max:100',
            'requestedEffectiveDate' => 'nullable|date',
        ]);

        $tenant = Tenant::query()->findOrFail($user->tenant_id);
        $plan = SubscriptionPlan::query()->whereKey($this->selectedPlanId)->where('is_active', true)->firstOrFail();

        try {
            $payment = app(SubscriptionService::class)->renewSubscription(
                $tenant,
                $plan,
                $this->billingCycle,
                null,
                'CASH',
                $this->transactionReference ?: null,
                false,
                null,
                $this->requestedEffectiveDate ?: null,
            );

            $this->feedbackMessage = 'Renewal request recorded as PENDING ('.$payment->billing_cycle.' · PKR '.number_format((float) $payment->amount).'). Platform finance will verify the physical cash and activate it.';
            $this->errorMessage = null;
            $this->transactionReference = '';
        } catch (\InvalidArgumentException $exception) {
            $this->feedbackMessage = null;
            $this->errorMessage = $exception->getMessage();
        }
    }

    public function requestUpgrade(): void
    {
        $this->requestPlanChange('UPGRADE');
    }

    public function requestDowngrade(): void
    {
        $this->requestPlanChange('DOWNGRADE');
    }

    private function requestPlanChange(string $changeType): void
    {
        $user = Auth::user();
        abort_unless($user && $user->tenant_id && $this->canManage($user), 403);

        $this->validate([
            'selectedPlanId' => 'required|integer|exists:subscription_plans,id',
            'transactionReference' => 'nullable|string|max:100',
            'requestedEffectiveDate' => 'nullable|date',
        ]);

        $tenant = Tenant::query()->findOrFail($user->tenant_id);
        $plan = SubscriptionPlan::query()->whereKey($this->selectedPlanId)->where('is_active', true)->firstOrFail();

        try {
            $service = app(SubscriptionService::class);
            $payment = $changeType === 'UPGRADE'
                ? $service->upgradeSubscription($tenant, $plan, 'CASH', $this->transactionReference ?: null, $this->requestedEffectiveDate ?: null)
                : $service->downgradeSubscription($tenant, $plan, 'CASH', $this->transactionReference ?: null, $this->requestedEffectiveDate ?: null);

            if ($payment === null) {
                $this->feedbackMessage = null;
                $this->errorMessage = 'This plan change cannot be requested from your current plan/status.';
            } else {
                $this->feedbackMessage = ucfirst(strtolower($changeType)).' request recorded as PENDING for verified CASH approval. Current entitlements remain unchanged.';
                $this->errorMessage = null;
                $this->transactionReference = '';
            }
        } catch (\InvalidArgumentException $exception) {
            $this->feedbackMessage = null;
            $this->errorMessage = $exception->getMessage();
        }
    }

    public function requestCancellation(): void
    {
        $user = Auth::user();
        abort_unless($user && $user->tenant_id && $this->canManage($user), 403);

        app(SubscriptionService::class)->requestCancellation(Tenant::query()->findOrFail($user->tenant_id), (int) $user->id);
        $this->feedbackMessage = 'Cancellation requested at the end of the current period. Access continues until expiry and your data is preserved.';
        $this->errorMessage = null;
    }

    public function resumeSubscription(): void
    {
        $user = Auth::user();
        abort_unless($user && $user->tenant_id && $this->canManage($user), 403);

        app(SubscriptionService::class)->resumeSubscription(Tenant::query()->findOrFail($user->tenant_id));
        $this->feedbackMessage = 'Cancellation withdrawn. Your subscription will continue.';
        $this->errorMessage = null;
    }

    private function canManage($user): bool
    {
        return $user->isTenantOwner() || PermissionMatrix::userCan($user, 'subscription.manage');
    }

    public function render()
    {
        $user = Auth::user();
        $tenant = Tenant::query()->with('subscriptionPlan')->findOrFail($user->tenant_id);
        $service = app(SubscriptionService::class);

        return view('livewire.subscription-portal', [
            'tenant' => $tenant,
            'plans' => SubscriptionPlan::query()->where('is_active', true)->orderBy('price_monthly')->get(),
            'payments' => SubscriptionPayment::query()->where('tenant_id', $tenant->id)->with(['plan', 'previousPlan', 'approvedBy'])->latest()->take(20)->get(),
            'history' => SubscriptionHistory::query()->where('tenant_id', $tenant->id)->with(['payment', 'actor'])->latest('occurred_at')->take(50)->get(),
            'billingEnabled' => $service->billingEnabled(),
            'daysRemaining' => $tenant->subscription_expires_at
                ? ($tenant->subscription_expires_at->isFuture() ? (int) now()->diffInDays($tenant->subscription_expires_at) : 0)
                : null,
        ]);
    }
}
