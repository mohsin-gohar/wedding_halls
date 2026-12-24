<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CashOnlyPayments;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
    public const GRACE_PERIOD_DAYS = 3;

    /**
     * Apply subscription lifecycle transitions once per tenant, even when
     * scheduler workers overlap. State changes and audit entries commit
     * atomically while the tenant row is locked.
     */
    public function checkAndExpireSubscriptions(): array
    {
        $now = Carbon::now();
        $expiredCount = 0;
        $warningCount = 0;
        $processedTenants = [];

        Tenant::query()
            ->whereIn('subscription_status', ['ACTIVE', 'TRIAL', 'GRACE_PERIOD'])
            ->where(function ($query): void {
                $query->whereNotNull('subscription_expires_at')
                    ->orWhere(function ($trialQuery): void {
                        $trialQuery->where('subscription_status', 'TRIAL')
                            ->whereNotNull('trial_ends_at');
                    });
            })
            ->select('id')
            ->chunkById(100, function ($candidates) use ($now, &$expiredCount, &$warningCount, &$processedTenants): void {
                foreach ($candidates as $candidate) {
                    $transition = DB::transaction(function () use ($candidate, $now): ?array {
                        $tenant = Tenant::query()
                            ->whereKey($candidate->getKey())
                            ->lockForUpdate()
                            ->first();

                        if (! $tenant || ! in_array($tenant->subscription_status, ['ACTIVE', 'TRIAL', 'GRACE_PERIOD'], true)) {
                            return null;
                        }

                        // Trial-only tenants may have no paid subscription expiry.
                        // Their explicit trial_ends_at date is the entitlement boundary.
                        if (! $tenant->subscription_expires_at) {
                            if ($tenant->subscription_status !== 'TRIAL' || ! $tenant->trial_ends_at || ! $now->greaterThan($tenant->trial_ends_at)) {
                                return null;
                            }

                            $tenant->update(['subscription_status' => 'EXPIRED']);
                            AuditLog::log(
                                'SUBSCRIPTION_EXPIRED',
                                "Tenant [{$tenant->name}] trial ended on [{$tenant->trial_ends_at->toDateTimeString()}] and transitioned to [EXPIRED].",
                                $tenant->id,
                                'Tenant',
                                (string) $tenant->id
                            );

                            return [
                                'tenant_id' => $tenant->id,
                                'name' => $tenant->name,
                                'action' => 'EXPIRED',
                                'expired_at' => $tenant->trial_ends_at->toIso8601String(),
                            ];
                        }

                        $expiresAt = $tenant->subscription_expires_at;
                        $graceEndsAt = $expiresAt->copy()->addDays(self::GRACE_PERIOD_DAYS);
                        $previousStatus = $tenant->subscription_status;

                        if ($now->greaterThan($graceEndsAt)) {
                            $tenant->update(['subscription_status' => 'EXPIRED']);
                            AuditLog::log(
                                'SUBSCRIPTION_EXPIRED',
                                "Tenant [{$tenant->name}] transitioned from [{$previousStatus}] to [EXPIRED]. Access restricted to renewal portal. All historical hall and booking data preserved.",
                                $tenant->id,
                                'Tenant',
                                (string) $tenant->id
                            );

                            if ($tenant->cancel_at_period_end) {
                                app(SubscriptionLifecycleService::class)->record(
                                    $tenant,
                                    'CANCELLATION_COMPLETED',
                                    fromPlan: $tenant->subscriptionPlan,
                                    fromStatus: $previousStatus,
                                    toStatus: 'EXPIRED',
                                    previousExpiresAt: $expiresAt->copy(),
                                    newExpiresAt: $expiresAt->copy(),
                                    effectiveAt: $expiresAt->copy(),
                                );
                            }

                            return [
                                'tenant_id' => $tenant->id,
                                'name' => $tenant->name,
                                'action' => 'EXPIRED',
                                'expired_at' => $expiresAt->toIso8601String(),
                            ];
                        }

                        if ($now->greaterThan($expiresAt) && $previousStatus !== 'GRACE_PERIOD') {
                            $tenant->update(['subscription_status' => 'GRACE_PERIOD']);
                            AuditLog::log(
                                'SUBSCRIPTION_GRACE_PERIOD',
                                "Tenant [{$tenant->name}] entered 3-day grace period. Final expiry will occur on [{$graceEndsAt->format('Y-m-d')}].",
                                $tenant->id,
                                'Tenant',
                                (string) $tenant->id
                            );

                            return [
                                'tenant_id' => $tenant->id,
                                'name' => $tenant->name,
                                'action' => 'GRACE_PERIOD',
                                'grace_ends_at' => $graceEndsAt->toIso8601String(),
                            ];
                        }

                        return null;
                    });

                    if ($transition === null) {
                        continue;
                    }

                    if ($transition['action'] === 'EXPIRED') {
                        $expiredCount++;
                    } else {
                        $warningCount++;
                    }

                    $processedTenants[] = $transition;
                    $this->notifyLifecycleTransition($transition);
                }
            }, 'id');

        return [
            'expired_count' => $expiredCount,
            'warning_count' => $warningCount,
            'details' => $processedTenants,
        ];
    }

    public function renewSubscription(
        Tenant $tenant,
        SubscriptionPlan $plan,
        string $billingCycle = 'MONTHLY',
        ?float $amount = null,
        string $paymentMethod = CashOnlyPayments::CASH,
        ?string $transactionReference = null,
        bool $autoApprove = false,
        ?int $approvedByUserId = null,
        ?string $requestedEffectiveDate = null,
    ): SubscriptionPayment {
        CashOnlyPayments::assert($paymentMethod, 'subscription payments');

        $billingCycle = strtoupper($billingCycle);
        if (! in_array($billingCycle, ['WEEKLY', 'MONTHLY', 'YEARLY'], true)) {
            throw new \InvalidArgumentException('Unsupported subscription billing cycle.');
        }

        $planAmount = round((float) match ($billingCycle) {
            'WEEKLY' => $plan->price_weekly ?? 0,
            'YEARLY' => $plan->price_yearly ?? 0,
            default => $plan->price_monthly ?? 0,
        }, 2);

        if ($planAmount <= 0) {
            throw new \InvalidArgumentException('The selected subscription plan has no valid price for this cycle.');
        }

        if ($amount !== null && abs(round($amount, 2) - $planAmount) > 0.009) {
            throw new \InvalidArgumentException('Subscription amount must match the selected plan price.');
        }

        $amount = $planAmount;

        if ($autoApprove) {
            if (! $approvedByUserId) {
                throw new \InvalidArgumentException('Instant subscription approval requires an approving Super Admin.');
            }

            $approver = User::query()->findOrFail($approvedByUserId);
            if (! $approver->isSuperAdmin()) {
                throw new \InvalidArgumentException('Only a Super Admin may instantly approve a subscription.');
            }
        }

        if (! $this->billingEnabled()) {
            throw new \InvalidArgumentException('SaaS billing is disabled; renewal submissions are blocked until BILLING_ENABLED=true.');
        }

        return DB::transaction(function () use ($tenant, $plan, $billingCycle, $amount, $paymentMethod, $transactionReference, $autoApprove, $approvedByUserId, $requestedEffectiveDate): SubscriptionPayment {
            // Serialize renewals for the same tenant. A stale caller model must
            // never overwrite a more recent expiry when two approvals overlap.
            $lockedTenant = Tenant::query()
                ->whereKey($tenant->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $requestedAt = Carbon::now();
            $previousPlan = $lockedTenant->subscription_plan_id
                ? SubscriptionPlan::query()->find($lockedTenant->subscription_plan_id)
                : null;
            $requestedEffectiveAt = $requestedEffectiveDate
                ? Carbon::parse($requestedEffectiveDate)
                : (($lockedTenant->subscription_expires_at && $lockedTenant->subscription_expires_at->isFuture())
                    ? $lockedTenant->subscription_expires_at->copy()
                    : $requestedAt->copy());

            $payment = SubscriptionPayment::create([
                'tenant_id' => $lockedTenant->id,
                'subscription_plan_id' => $plan->id,
                'previous_subscription_plan_id' => $lockedTenant->subscription_plan_id,
                'billing_cycle' => $billingCycle,
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'transaction_reference' => $transactionReference ?? ('RG-PAY-'.strtoupper(bin2hex(random_bytes(4)))),
                'status' => $autoApprove ? 'APPROVED' : 'PENDING',
                'lifecycle_state' => $autoApprove ? 'RENEWAL_APPROVED' : 'RENEWAL_REQUESTED',
                'change_type' => 'RENEWAL',
                'requested_at' => $requestedAt,
                'requested_effective_at' => $requestedEffectiveAt,
                'approved_by_user_id' => $autoApprove ? $approvedByUserId : null,
                'approved_at' => $autoApprove ? Carbon::now() : null,
                'notes' => $autoApprove ? 'Instant renewal activated by Super Admin.' : 'Manual cash payment submitted; pending Super Admin verification.',
            ]);

            app(SubscriptionLifecycleService::class)->record(
                $lockedTenant,
                'RENEWAL_REQUESTED',
                $payment,
                $previousPlan,
                $plan,
                $lockedTenant->billing_cycle,
                $billingCycle,
                $lockedTenant->subscription_status,
                $lockedTenant->subscription_status,
                $lockedTenant->subscription_expires_at?->copy(),
                null,
                $requestedEffectiveAt,
                auth()->id() ? (int) auth()->id() : null,
                ['requested_at' => $requestedAt->toIso8601String(), 'rewards' => 'none'],
            );
            app(SubscriptionLifecycleService::class)->record($lockedTenant, 'PAYMENT_PENDING', $payment, $previousPlan, $plan, effectiveAt: $requestedEffectiveAt, actorUserId: auth()->id() ? (int) auth()->id() : null);

            if ($autoApprove) {
                $this->applyApprovedSubscription($lockedTenant, $plan, $billingCycle, $requestedEffectiveAt, $payment, $approvedByUserId);
            }

            return $payment;
        });
    }

    public function applyApprovedSubscription(
        Tenant $tenant,
        SubscriptionPlan $plan,
        string $billingCycle,
        ?Carbon $effectiveAt = null,
        ?SubscriptionPayment $payment = null,
        ?int $actorUserId = null,
    ): void {
        $now = Carbon::now();
        $baseDate = $effectiveAt
            ? $effectiveAt->copy()
            : (($tenant->subscription_expires_at && $tenant->subscription_expires_at->isFuture())
                ? $tenant->subscription_expires_at->copy()
                : $now->copy());

        $newExpiresAt = match (strtoupper($billingCycle)) {
            'WEEKLY' => $baseDate->copy()->addDays(7),
            'YEARLY' => $baseDate->copy()->addYear(),
            default => $baseDate->copy()->addMonth(),
        };

        $fromPlan = $tenant->subscription_plan_id ? SubscriptionPlan::query()->find($tenant->subscription_plan_id) : null;
        $fromBillingCycle = $tenant->billing_cycle;
        $fromStatus = $tenant->subscription_status;
        $previousExpiresAt = $tenant->subscription_expires_at?->copy();

        // Opt-in proration only. When disabled (the shipped default) this is a
        // no-op: no credit is computed, persisted or applied to the renewal.
        $proration = app(SubscriptionProrationService::class);
        if ($proration->isEnabled()) {
            $proration->creditForChange(
                $fromPlan,
                $fromBillingCycle,
                $tenant->subscription_starts_at?->copy(),
                $previousExpiresAt,
                $baseDate,
                $newExpiresAt,
                $payment?->id ? (string) $payment->id : null,
                (string) $tenant->id
            );
        }

        $tenant->update([
            'subscription_plan_id' => $plan->id,
            'subscription_plan' => $plan->name,
            'billing_cycle' => strtoupper($billingCycle),
            'subscription_status' => 'ACTIVE',
            'subscription_starts_at' => $baseDate,
            'subscription_expires_at' => $newExpiresAt,
            'is_active' => true,
        ]);

        if ($payment) {
            $payment->update([
                'lifecycle_state' => 'PLAN_CHANGE_APPLIED',
                'applied_at' => $now,
                'effective_at' => $baseDate,
                'approved_effective_at' => $baseDate,
                'requested_effective_at' => $payment->requested_effective_at ?? $baseDate,
            ]);
        }

        app(SubscriptionLifecycleService::class)->record(
            $tenant,
            'PLAN_CHANGE_APPLIED',
            $payment,
            $fromPlan,
            $plan,
            $fromBillingCycle,
            strtoupper($billingCycle),
            $fromStatus,
            'ACTIVE',
            $previousExpiresAt,
            $newExpiresAt,
            $baseDate,
            $actorUserId,
            ['approved_at' => $now->toIso8601String()],
        );

        AuditLog::log(
            'SUBSCRIPTION_RENEWED',
            "Tenant [{$tenant->name}] subscription renewed for [{$plan->name}] on [{$billingCycle}] cycle until [{$newExpiresAt->format('Y-m-d H:i')}].",
            $tenant->id,
            'Tenant',
            (string) $tenant->id
        );
    }

    /**
     * During free launch an approved vendor can request another complimentary
     * window from a Super Admin, without money, plan changes or unsuspension.
     */
    public function grantComplimentaryExtension(string $tenantId, User $actor): bool
    {
        if (! $actor->isSuperAdmin() || $this->billingEnabled()) {
            return false;
        }

        return DB::transaction(function () use ($tenantId): bool {
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $expiry = $tenant->subscription_expires_at ?? $tenant->trial_ends_at;
            if (! $tenant->isVerified()
                || ! in_array($tenant->subscription_status, ['ACTIVE', 'TRIAL', 'GRACE_PERIOD', 'EXPIRED'], true)
                || $tenant->cancel_at_period_end || $tenant->cancellation_requested_at
                || ! $expiry || $expiry->isFuture()) {
                return false;
            }

            $days = max(1, (int) config('platform.free_access_days', 30));
            $until = Carbon::now()->addDays($days);
            $tenant->update([
                'subscription_status' => 'ACTIVE',
                'subscription_expires_at' => $until,
            ]);
            AuditLog::log(
                'COMPLIMENTARY_ACCESS_EXTENDED',
                "Super Admin granted a {$days}-day no-charge extension until {$until->toDateTimeString()}.",
                $tenant->id,
                'Tenant',
                (string) $tenant->id
            );

            return true;
        });
    }

    public function isLocked(Tenant $tenant): bool
    {
        $status = strtoupper((string) $tenant->subscription_status);

        if (in_array($status, ['SUSPENDED', 'EXPIRED', 'CANCELLED', 'PAST_DUE'], true)) {
            return true;
        }

        $expiresAt = $tenant->subscription_expires_at;
        if ($expiresAt && $expiresAt->isPast()) {
            return Carbon::now()->greaterThan($expiresAt->copy()->addDays(self::GRACE_PERIOD_DAYS));
        }

        if (! $expiresAt && $status === 'TRIAL' && $tenant->trial_ends_at) {
            $trialEnds = $tenant->trial_ends_at instanceof Carbon
                ? $tenant->trial_ends_at
                : Carbon::parse($tenant->trial_ends_at);

            return Carbon::now()->greaterThan($trialEnds);
        }

        return false;
    }

    public function downgradeSubscription(Tenant $tenant, SubscriptionPlan $newPlan, ?string $paymentMethod = CashOnlyPayments::CASH, ?string $transactionReference = null, ?string $requestedEffectiveDate = null): ?SubscriptionPayment
    {
        CashOnlyPayments::assert($paymentMethod ?? CashOnlyPayments::CASH, 'subscription payments');

        // Cannot downgrade from a non-payable state
        if (! in_array($tenant->subscription_status, ['ACTIVE'], true)) {
            return null;
        }

        // Cannot downgrade to the same plan
        if ($tenant->subscription_plan_id === $newPlan->id) {
            return null;
        }

        // Enforce: free tier can only upgrade, never downgrade
        if ($tenant->subscriptionPlan?->isFreeTier()) {
            return null; // Free tier tenants cannot downgrade
        }

        // Cannot downgrade to free tier via this flow (use upgradeSubscription instead)
        if ($newPlan->isFreeTier()) {
            return null;
        }

        // Payment amount based on new plan and billing cycle
        $billingCycle = $tenant->billing_cycle ?? 'MONTHLY';
        $planAmount = round((float) match ($billingCycle) {
            'WEEKLY' => $newPlan->price_weekly ?? 0,
            'YEARLY' => $newPlan->price_yearly ?? 0,
            default => $newPlan->price_monthly ?? 0,
        }, 2);

        if ($planAmount <= 0) {
            return null;
        }

        // Process cash payment (per cash-only policy)
        if (! $this->billingEnabled()) {
            return null;
        }

        return DB::transaction(function () use ($tenant, $newPlan, $transactionReference, $planAmount, $billingCycle, $paymentMethod, $requestedEffectiveDate): ?SubscriptionPayment {
            $lockedTenant = Tenant::query()
                ->whereKey($tenant->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $payment = SubscriptionPayment::create([
                'tenant_id' => $lockedTenant->id,
                'subscription_plan_id' => $newPlan->id,
                'previous_subscription_plan_id' => $lockedTenant->subscription_plan_id,
                'billing_cycle' => $billingCycle,
                'amount' => $planAmount,
                'payment_method' => $paymentMethod ?? CashOnlyPayments::CASH,
                'status' => 'PENDING',
                'lifecycle_state' => 'DOWNGRADE_REQUESTED',
                'change_type' => 'DOWNGRADE',
                'requested_at' => Carbon::now(),
                'requested_effective_at' => $requestedEffectiveDate
                    ? Carbon::parse($requestedEffectiveDate)
                    : ($lockedTenant->subscription_expires_at?->copy() ?? Carbon::now()),
                'transaction_reference' => $transactionReference ?? ('RG-SUB-'.strtoupper(bin2hex(random_bytes(4)))),
                'notes' => 'Subscription downgrade request; awaiting verified CASH approval by platform finance.',
            ]);

            // The plan is NOT applied here. Entitlements remain on the current
            // contract until platform finance verifies the physical cash and a
            // Super Admin approves the payment (AdminDashboard::approveSubscriptionPayment).
            AuditLog::log(
                'SUBSCRIPTION_DOWNGRADE_REQUESTED',
                "Tenant [{$lockedTenant->name}] requested a downgrade to [{$newPlan->name}]; payment [{$payment->id}] is PENDING cash verification.",
                $lockedTenant->id,
                'SubscriptionPayment',
                (string) $payment->id
            );

            $lifecycle = app(SubscriptionLifecycleService::class);
            $previousPlan = $lockedTenant->subscription_plan_id ? SubscriptionPlan::query()->find($lockedTenant->subscription_plan_id) : null;
            $lifecycle->record($lockedTenant, 'DOWNGRADE_REQUESTED', $payment, $previousPlan, $newPlan, $lockedTenant->billing_cycle, $billingCycle, $lockedTenant->subscription_status, $lockedTenant->subscription_status, $lockedTenant->subscription_expires_at?->copy(), null, $payment->requested_effective_at, auth()->id() ? (int) auth()->id() : null);
            $lifecycle->record($lockedTenant, 'PAYMENT_PENDING', $payment, $previousPlan, $newPlan, effectiveAt: $payment->requested_effective_at, actorUserId: auth()->id() ? (int) auth()->id() : null);

            return $payment;
        });
    }

    public function upgradeSubscription(Tenant $tenant, SubscriptionPlan $newPlan, ?string $paymentMethod = CashOnlyPayments::CASH, ?string $transactionReference = null, ?string $requestedEffectiveDate = null): ?SubscriptionPayment
    {
        CashOnlyPayments::assert($paymentMethod ?? CashOnlyPayments::CASH, 'subscription payments');

        // Cannot upgrade from a non-payable state
        if (! in_array($tenant->subscription_status, ['ACTIVE', 'TRIAL'], true)) {
            return null;
        }

        // Cannot upgrade to the same plan
        if ($tenant->subscription_plan_id === $newPlan->id) {
            return null;
        }

        // Enforce: free tier can only upgrade, never downgrade
        if ($tenant->subscriptionPlan?->isFreeTier() && ! $newPlan->isFreeTier()) {
            // Allow upgrade from free to paid
        } elseif (! $tenant->subscriptionPlan?->isFreeTier() && $newPlan->isFreeTier()) {
            return null; // Cannot downgrade to free tier via this flow
        }

        // Payment amount based on new plan and billing cycle
        $billingCycle = $tenant->billing_cycle ?? 'MONTHLY';
        $planAmount = round((float) match ($billingCycle) {
            'WEEKLY' => $newPlan->price_weekly ?? 0,
            'YEARLY' => $newPlan->price_yearly ?? 0,
            default => $newPlan->price_monthly ?? 0,
        }, 2);

        if ($planAmount <= 0) {
            return null;
        }

        // Process cash payment (per cash-only policy)
        if (! $this->billingEnabled()) {
            return null;
        }

        return DB::transaction(function () use ($tenant, $newPlan, $transactionReference, $planAmount, $billingCycle, $paymentMethod, $requestedEffectiveDate): ?SubscriptionPayment {
            $lockedTenant = Tenant::query()
                ->whereKey($tenant->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $payment = SubscriptionPayment::create([
                'tenant_id' => $lockedTenant->id,
                'subscription_plan_id' => $newPlan->id,
                'previous_subscription_plan_id' => $lockedTenant->subscription_plan_id,
                'billing_cycle' => $billingCycle,
                'amount' => $planAmount,
                'payment_method' => $paymentMethod ?? CashOnlyPayments::CASH,
                'status' => 'PENDING',
                'lifecycle_state' => 'UPGRADE_REQUESTED',
                'change_type' => 'UPGRADE',
                'requested_at' => Carbon::now(),
                'requested_effective_at' => $requestedEffectiveDate
                    ? Carbon::parse($requestedEffectiveDate)
                    : ($lockedTenant->subscription_expires_at?->copy() ?? Carbon::now()),
                'transaction_reference' => $transactionReference ?? ('RG-SUB-'.strtoupper(bin2hex(random_bytes(4)))),
                'notes' => 'Subscription upgrade request; awaiting verified CASH approval by platform finance.',
            ]);

            // The plan is NOT applied here. Entitlements remain on the current
            // contract until platform finance verifies the physical cash and a
            // Super Admin approves the payment (AdminDashboard::approveSubscriptionPayment).
            AuditLog::log(
                'SUBSCRIPTION_UPGRADE_REQUESTED',
                "Tenant [{$lockedTenant->name}] requested an upgrade to [{$newPlan->name}]; payment [{$payment->id}] is PENDING cash verification.",
                $lockedTenant->id,
                'SubscriptionPayment',
                (string) $payment->id
            );

            $lifecycle = app(SubscriptionLifecycleService::class);
            $previousPlan = $lockedTenant->subscription_plan_id ? SubscriptionPlan::query()->find($lockedTenant->subscription_plan_id) : null;
            $lifecycle->record($lockedTenant, 'UPGRADE_REQUESTED', $payment, $previousPlan, $newPlan, $lockedTenant->billing_cycle, $billingCycle, $lockedTenant->subscription_status, $lockedTenant->subscription_status, $lockedTenant->subscription_expires_at?->copy(), null, $payment->requested_effective_at, auth()->id() ? (int) auth()->id() : null);
            $lifecycle->record($lockedTenant, 'PAYMENT_PENDING', $payment, $previousPlan, $newPlan, effectiveAt: $payment->requested_effective_at, actorUserId: auth()->id() ? (int) auth()->id() : null);

            return $payment;
        });
    }

    /** Server-side SaaS billing master switch (BILLING_ENABLED). */
    public function billingEnabled(): bool
    {
        return (bool) config('platform.billing_enabled', false);
    }

    /**
     * Vendor requests cancellation at the end of the paid period. Access is
     * not cut early and no data is deleted; the flag is audited.
     */
    public function requestCancellation(Tenant $tenant, ?int $actorUserId = null): void
    {
        DB::transaction(function () use ($tenant, $actorUserId): void {
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->cancel_at_period_end) {
                return;
            }

            $locked->update([
                'cancel_at_period_end' => true,
                'cancellation_requested_at' => Carbon::now(),
            ]);

            AuditLog::log(
                'SUBSCRIPTION_CANCELLATION_REQUESTED',
                "Tenant [{$locked->name}] requested cancellation at period end; access continues until [".($locked->subscription_expires_at?->format('Y-m-d') ?? 'expiry').'] and data is preserved.',
                $locked->id,
                'Tenant',
                (string) $locked->id
            );

            app(SubscriptionLifecycleService::class)->record(
                $locked,
                'CANCELLATION_REQUESTED',
                fromPlan: $locked->subscriptionPlan,
                fromStatus: $locked->subscription_status,
                toStatus: $locked->subscription_status,
                previousExpiresAt: $locked->subscription_expires_at?->copy(),
                newExpiresAt: $locked->subscription_expires_at?->copy(),
                effectiveAt: $locked->subscription_expires_at?->copy(),
                actorUserId: $actorUserId,
            );
        });
    }

    /** Withdraw a pending cancellation request (before the period ends). */
    public function resumeSubscription(Tenant $tenant): void
    {
        DB::transaction(function () use ($tenant): void {
            $locked = Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->cancel_at_period_end) {
                return;
            }

            $locked->update([
                'cancel_at_period_end' => false,
                'cancellation_requested_at' => null,
            ]);

            AuditLog::log(
                'SUBSCRIPTION_CANCELLATION_WITHDRAWN',
                "Tenant [{$locked->name}] withdrew the cancellation request.",
                $locked->id,
                'Tenant',
                (string) $locked->id
            );
        });
    }

    /**
     * In-app notification for a lifecycle transition. Transport failures
     * (mail/SMS/webhook) must never roll back or break the financial state
     * transition that already committed.
     */
    private function notifyLifecycleTransition(array $transition): void
    {
        try {
            $tenantId = (string) $transition['tenant_id'];
            $recipients = User::query()
                ->where('tenant_id', $tenantId)
                ->whereNotIn('role', ['ROLE_CUSTOMER'])
                ->where('status', 'ACTIVE')
                ->pluck('id');

            $notification = app(NotificationService::class);
            $billingEnabled = $this->billingEnabled();

            foreach ($recipients as $userId) {
                if ($transition['action'] === 'EXPIRED') {
                    $notification->send(
                        (string) $userId,
                        'SUBSCRIPTION_EXPIRED',
                        'Subscription expired',
                        $billingEnabled
                            ? 'Your subscription has expired. Historical hall, booking and financial data is preserved. Renew from your subscription portal to restore full access.'
                            : 'Your complimentary access window has ended. Historical hall, booking and financial data is preserved. Contact the platform administrator to request a no-charge extension if eligible; paid renewal is disabled.',
                        $tenantId
                    );
                } else {
                    $notification->send(
                        (string) $userId,
                        'SUBSCRIPTION_GRACE_PERIOD',
                        'Subscription grace period',
                        $billingEnabled
                            ? 'Your subscription has expired and entered the 3-day grace period. Please renew to avoid losing access to paid features.'
                            : 'Your complimentary access window has ended and entered the 3-day grace period. Contact the platform administrator to request a no-charge extension if eligible before operations lock; paid renewal is disabled.',
                        $tenantId
                    );
                }
            }
        } catch (\Throwable $exception) {
            // Best-effort only; the authoritative transition above is already committed.
        }
    }
}
