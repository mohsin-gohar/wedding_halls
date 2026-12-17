<?php

namespace App\Services;

use App\Exceptions\ServiceBookingException;
use App\Models\AuditLog;
use App\Models\VendorPayout;
use App\Models\VendorWallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Config-gated commission withholding for vendor payouts.
 *
 * IMPORTANT: this service is completely inert unless
 * platform.commission.withholding_enabled is true. With the flag off it does
 * no reads or writes and returns 0.0, so the existing settlement/payout
 * behaviour is preserved exactly.
 *
 * When enabled, a configurable percentage of a processed vendor payout is
 * held back in the existing wallet ledger (never in a parallel money store):
 *   - a tenant-scoped, atomic DEBIT (source COMMISSION_WITHHOLDING) records
 *     the hold and the release date;
 *   - the payout engine pays out (amount - withheld) instead of the full
 *     amount;
 *   - releaseForPayout() posts the matching CREDIT after the hold period.
 *
 * All amounts are handled in integer minor units (paise) to avoid float drift,
 * are clamped to [0, payout amount, wallet balance], and the payout id is the
 * idempotency key so replaying an operation never withholds twice.
 *
 * No rates ship enabled: every default is zero/disabled until an owner sets
 * the env values explicitly.
 */
class CommissionWithholdingService
{
    public const SOURCE_WITHHOLDING = 'COMMISSION_WITHHOLDING';

    public const SOURCE_RELEASE = 'COMMISSION_WITHHOLDING_RELEASE';

    public const ACTION_WITHHELD = 'COMMISSION_WITHHOLDING_APPLIED';

    public const ACTION_RELEASED = 'COMMISSION_WITHHOLDING_RELEASED';

    /** True only when the owner explicitly opted in via config/env. */
    public function isEnabled(): bool
    {
        return (bool) config('platform.commission.withholding_enabled', false);
    }

    /**
     * Pure calculation: amount to withhold from a payout, in major units.
     * Uses integer minor-unit math; clamped and never negative.
     */
    public function calculateWithholding(float $amount, ?float $availableBalance = null): float
    {
        $amountMinor = $this->toMinor($amount);
        if ($amountMinor <= 0) {
            return 0.0;
        }

        // Payouts below the configured minimum are paid in full (no hold).
        $thresholdMinor = $this->toMinor((float) config('platform.commission.minimum_payout_threshold', 0));
        if ($amountMinor < $thresholdMinor) {
            return 0.0;
        }

        // Basis points: 1 bp = 0.01%. Clamp to 0..100% to keep the integer
        // product inside 64-bit range and prevent pathological rates.
        $percent = max(0.0, min(100.0, (float) config('platform.commission.withholding_rate_percent', 0)));
        $rateBps = (int) round($percent * 100);
        if ($rateBps <= 0) {
            return 0.0;
        }

        $withheldMinor = intdiv($amountMinor * $rateBps, 10000);

        $capMinor = $this->toMinor((float) config('platform.commission.withholding_cap_amount', 0));
        if ($capMinor > 0) {
            $withheldMinor = min($withheldMinor, $capMinor);
        }

        // Never withhold more than the payout or more than the wallet holds.
        $withheldMinor = max(0, min($withheldMinor, $amountMinor));
        if ($availableBalance !== null) {
            $withheldMinor = min($withheldMinor, max(0, $this->toMinor($availableBalance)));
        }

        return round($withheldMinor / 100, 2);
    }

    /**
     * Apply the hold for a payout. Returns the amount withheld (0 = no-op).
     * The payout id is the idempotency key: replaying never withholds twice.
     */
    public function withholdForPayout(VendorPayout $payout, ?int $actorUserId = null): float
    {
        if (! $this->isEnabled()) {
            return 0.0;
        }

        return DB::transaction(function () use ($payout, $actorUserId): float {
            $locked = VendorPayout::query()->whereKey($payout->id)->lockForUpdate()->first();
            if (! $locked) {
                return 0.0;
            }

            // Idempotent replay: an existing hold for this payout wins.
            if ($this->hasEntry((string) $locked->tenant_id, (string) $locked->id, self::SOURCE_WITHHOLDING, 'DEBIT')) {
                return 0.0;
            }

            $wallet = VendorWallet::query()
                ->where('tenant_id', $locked->tenant_id)
                ->where('is_primary', true)
                ->lockForUpdate()
                ->first();
            if (! $wallet) {
                return 0.0;
            }

            $withheld = $this->calculateWithholding((float) $locked->amount, (float) $wallet->balance);
            if ($withheld <= 0) {
                return 0.0;
            }

            // Atomic, tenant-scoped debit: the guard stops an overdraw and a
            // concurrent balance change cannot be posted twice.
            $affected = VendorWallet::query()
                ->whereKey($wallet->id)
                ->where('tenant_id', $locked->tenant_id)
                ->where('balance', '>=', $withheld)
                ->decrement('balance', $withheld);

            if ($affected !== 1) {
                throw ServiceBookingException::invalidState(
                    'Commission withholding could not be posted: the vendor wallet balance changed concurrently.'
                );
            }

            $balanceAfter = (float) VendorWallet::query()->findOrFail($wallet->id)->balance;
            $releaseOn = Carbon::now()->addDays($this->holdPeriodDays())->toDateString();
            $actor = $actorUserId !== null ? ' by user '.$actorUserId : '';

            WalletTransaction::create([
                'tenant_id' => (string) $locked->tenant_id,
                'vendor_wallet_id' => $wallet->id,
                'type' => 'DEBIT',
                'source' => self::SOURCE_WITHHOLDING,
                'amount' => $withheld,
                'balance_after' => $balanceAfter,
                'service_booking_id' => $locked->service_booking_id,
                'vendor_payout_id' => $locked->id,
                'reference' => $this->referenceFor($locked),
                'note' => 'Commission withheld from vendor payout '.$locked->reference.'; releasable on '.$releaseOn.'.',
            ]);

            AuditLog::log(
                self::ACTION_WITHHELD,
                'Commission withholding of PKR '.number_format($withheld, 2).' applied'.$actor.' to vendor payout '.$locked->reference.'; releasable on '.$releaseOn.'.',
                (string) $locked->tenant_id,
                VendorPayout::class,
                (string) $locked->id
            );

            return $withheld;
        });
    }

    /**
     * Release a previously withheld amount back into the vendor wallet after
     * the hold period. Idempotent: a second call never credits twice.
     * Returns the amount released (0 while the flag is off or still held).
     */
    public function releaseForPayout(VendorPayout $payout, ?int $actorUserId = null): float
    {
        if (! $this->isEnabled()) {
            return 0.0;
        }

        return DB::transaction(function () use ($payout, $actorUserId): float {
            $tenantId = (string) $payout->tenant_id;
            $reference = $this->referenceFor($payout);

            // Idempotent replay: one release credit per withheld payout.
            if ($this->hasEntry($tenantId, null, self::SOURCE_RELEASE, 'CREDIT', $reference)) {
                return 0.0;
            }

            $hold = WalletTransaction::query()
                ->where('tenant_id', $tenantId)
                ->where('vendor_payout_id', $payout->id)
                ->where('source', self::SOURCE_WITHHOLDING)
                ->where('type', 'DEBIT')
                ->first();
            if (! $hold) {
                return 0.0;
            }

            $eligibleAt = Carbon::parse($hold->created_at)->addDays($this->holdPeriodDays());
            if (Carbon::now()->lessThan($eligibleAt)) {
                return 0.0;
            }

            $amount = round((float) $hold->amount, 2);
            if ($amount <= 0) {
                return 0.0;
            }

            $wallet = VendorWallet::query()
                ->whereKey($hold->vendor_wallet_id)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();
            if (! $wallet) {
                return 0.0;
            }

            $wallet->increment('balance', $amount);
            $balanceAfter = (float) $wallet->fresh()->balance;
            $actor = $actorUserId !== null ? ' by user '.$actorUserId : '';

            WalletTransaction::create([
                'tenant_id' => $tenantId,
                'vendor_wallet_id' => $wallet->id,
                'type' => 'CREDIT',
                'source' => self::SOURCE_RELEASE,
                'amount' => $amount,
                'balance_after' => $balanceAfter,
                'service_booking_id' => $hold->service_booking_id,
                'vendor_payout_id' => (string) $payout->id,
                'reference' => $reference,
                'note' => 'Commission withholding released for vendor payout '.$payout->reference.'.',
            ]);

            AuditLog::log(
                self::ACTION_RELEASED,
                'Commission withholding of PKR '.number_format($amount, 2).' released'.$actor.' for vendor payout '.$payout->reference.'.',
                $tenantId,
                VendorPayout::class,
                (string) $payout->id
            );

            return $amount;
        });
    }

    private function holdPeriodDays(): int
    {
        return max(0, (int) config('platform.commission.hold_period_days', 0));
    }

    private function referenceFor(VendorPayout $payout): string
    {
        return 'WH-'.$payout->id;
    }

    private function hasEntry(
        string $tenantId,
        ?string $payoutId,
        string $source,
        string $type,
        ?string $reference = null
    ): bool {
        return WalletTransaction::query()
            ->where('tenant_id', $tenantId)
            ->when($payoutId !== null, fn ($query) => $query->where('vendor_payout_id', $payoutId))
            ->when($reference !== null, fn ($query) => $query->where('reference', $reference))
            ->where('source', $source)
            ->where('type', $type)
            ->exists();
    }

    private function toMinor(float $amount): int
    {
        if (! is_finite($amount)) {
            return 0;
        }

        return (int) round($amount * 100);
    }
}
