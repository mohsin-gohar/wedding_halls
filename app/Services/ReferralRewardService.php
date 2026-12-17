<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Referral;
use App\Models\ReferralConversion;
use App\Models\ReferralReward;
use App\Models\ServiceBooking;
use App\Models\User;
use App\Models\VendorWallet;
use App\Models\WalletTransaction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Config-gated referral rewards.
 *
 * The feature is completely inert while referral.rewards_enabled is false:
 * no money moves, no ledger row, no reward record and no extra audit entries.
 * Once an owner enables it AND configures a positive fixed amount, a qualified
 * conversion can be rewarded exactly once by crediting the referrer's existing
 * primary vendor wallet — the same wallet/ledger used by commissions/payouts.
 */
class ReferralRewardService
{
    public const TYPE_FIXED = 'FIXED';

    public const ELIGIBILITY_QUALIFIED = 'QUALIFIED';

    public const ELIGIBILITY_FIRST_COMPLETED_BOOKING = 'FIRST_COMPLETED_BOOKING';

    /**
     * Issue (or safely replay) the reward for an eligible qualified conversion.
     *
     * Returns null when rewards are disabled, misconfigured, ineligible, capped
     * or when the referrer has no primary wallet. An identical replay returns
     * the canonical reward without issuing a second payment.
     */
    public function issueForConversion(ReferralConversion $conversion, ?int $actorUserId = null): ?ReferralReward
    {
        // Disabled must be a true no-op — identical to the pre-feature flow.
        if (! (bool) config('referral.rewards_enabled', false)) {
            return null;
        }

        $amount = $this->configuredAmount();
        $source = $this->configuredSource();
        if ($amount === null || $source === null) {
            $this->audit('REFERRAL_REWARD_SKIPPED', $conversion, 'Rewards enabled but no valid fixed amount/source is configured.');

            return null;
        }

        $referral = $conversion->referral;
        $referrer = $referral?->owner;
        $referred = $conversion->referredUser;

        if (! $referral || ! $referrer || ! $referred) {
            $this->audit('REFERRAL_REWARD_SKIPPED', $conversion, 'Reward skipped: missing referral, referrer or referred user.');

            return null;
        }

        // Defence in depth: attribution already blocks self-referrals, but a
        // reward must never be paid to the referring customer for themselves.
        if ($this->isSameIdentity($referrer, $referred)) {
            $this->audit('REFERRAL_REWARD_BLOCKED_SELF', $conversion, 'Reward blocked: self-referral.');

            return null;
        }

        if ($referral->status !== Referral::STATUS_ACTIVE
            || ($referral->expires_at && $referral->expires_at->isPast())) {
            $this->audit('REFERRAL_REWARD_SKIPPED', $conversion, 'Reward skipped: referral is no longer active.');

            return null;
        }

        if ($conversion->status !== ReferralConversion::STATUS_QUALIFIED) {
            $this->audit('REFERRAL_REWARD_SKIPPED', $conversion, 'Reward skipped: conversion is not qualified.');

            return null;
        }

        if (! $this->withinExpiryWindow($conversion)) {
            $this->audit('REFERRAL_REWARD_SKIPPED', $conversion, 'Reward skipped: conversion is past the reward expiry window.');

            return null;
        }

        if ($this->requiresCompletedBooking() && ! $this->referredHasQualifyingBooking($referred)) {
            $this->audit('REFERRAL_REWARD_SKIPPED', $conversion, 'Reward skipped: referred customer has no completed or paid booking.');

            return null;
        }

        try {
            return DB::transaction(function () use ($conversion, $referral, $referrer, $referred, $amount, $source, $actorUserId): ?ReferralReward {
                // Re-read under lock so a concurrent qualification cannot slip
                // past the status check before the reward is recorded.
                $locked = ReferralConversion::query()->whereKey($conversion->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== ReferralConversion::STATUS_QUALIFIED) {
                    return null;
                }

                // The unique conversion_id is the idempotency authority. An
                // exact replay returns the canonical row, never a second payout.
                $existing = ReferralReward::query()->where('conversion_id', $locked->id)->lockForUpdate()->first();
                if ($existing) {
                    return $existing;
                }

                $cap = (int) config('referral.reward_cap_per_customer', 1);
                $issued = ReferralReward::query()->where('referrer_user_id', $referrer->id)->count();
                if ($cap > 0 && $issued >= $cap) {
                    $this->audit('REFERRAL_REWARD_CAP_REACHED', $locked, 'Reward blocked: per-customer cap reached.');

                    return null;
                }

                // No parallel money store: credit the referrer's real primary
                // wallet with the same atomic increment + ledger write pattern
                // used by service-booking settlement.
                $wallet = VendorWallet::query()
                    ->where('tenant_id', $referrer->tenant_id)
                    ->where('user_id', $referrer->id)
                    ->where('is_primary', true)
                    ->lockForUpdate()
                    ->first();

                if (! $wallet) {
                    $this->audit('REFERRAL_REWARD_SKIPPED', $locked, 'Reward skipped: referrer has no primary vendor wallet.');

                    return null;
                }

                $wallet->increment('balance', $amount);
                $balance = (float) $wallet->fresh()->balance;

                $transaction = WalletTransaction::create([
                    'tenant_id' => $wallet->tenant_id,
                    'vendor_wallet_id' => $wallet->id,
                    'type' => 'CREDIT',
                    'source' => $source,
                    'amount' => $amount,
                    'balance_after' => $balance,
                    'service_booking_id' => null,
                    'vendor_payout_id' => null,
                    'reference' => 'REFERRAL_REWARD:'.$locked->id,
                    'note' => 'Referral reward credited for conversion ['.$locked->id.'].',
                ]);

                $reward = ReferralReward::create([
                    'conversion_id' => $locked->id,
                    'referral_id' => $referral->id,
                    'referrer_user_id' => $referrer->id,
                    'referred_user_id' => $referred->id,
                    'tenant_id' => $wallet->tenant_id,
                    'vendor_wallet_id' => $wallet->id,
                    'wallet_transaction_id' => $transaction->id,
                    'type' => ReferralReward::TYPE_FIXED,
                    'amount' => $amount,
                    'status' => ReferralReward::STATUS_ISSUED,
                    'note' => $actorUserId !== null ? 'Issued by admin '.$actorUserId.'.' : null,
                ]);

                AuditLog::log(
                    'REFERRAL_REWARD_ISSUED',
                    'Referral reward of PKR '.number_format($amount, 2).' credited to user ['.$referrer->id.'] for conversion ['.$locked->id.'].',
                    (string) $wallet->tenant_id,
                    'ReferralReward',
                    (string) $reward->id
                );

                return $reward;
            });
        } catch (QueryException $exception) {
            // A concurrent insert can win the unique-conversion_id race. Return
            // the winner's row instead of paying twice; rethrow real failures.
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            return ReferralReward::query()->where('conversion_id', $conversion->id)->first();
        }
    }

    /** True when the stricter completed-booking eligibility is configured. */
    public function requiresCompletedBooking(): bool
    {
        return strtoupper((string) config('referral.reward_eligibility', self::ELIGIBILITY_QUALIFIED))
            === self::ELIGIBILITY_FIRST_COMPLETED_BOOKING;
    }

    private function configuredAmount(): ?float
    {
        $amount = round((float) config('referral.reward_amount', 0), 2);
        $type = strtoupper((string) config('referral.reward_type', self::TYPE_FIXED));

        if ($type !== self::TYPE_FIXED || $amount <= 0) {
            return null;
        }

        return $amount;
    }

    private function configuredSource(): ?string
    {
        $source = strtoupper((string) config('referral.reward_ledger_source', 'REFERRAL_REWARD'));

        return in_array($source, WalletTransaction::SOURCES, true) ? $source : null;
    }

    private function withinExpiryWindow(ReferralConversion $conversion): bool
    {
        $days = (int) config('referral.reward_expiry_days', 365);
        if ($days <= 0 || ! $conversion->converted_at) {
            return true;
        }

        return ! $conversion->converted_at->lt(now()->subDays($days));
    }

    /** The referred customer must have a completed or fully paid booking. */
    private function referredHasQualifyingBooking(User $referred): bool
    {
        return ServiceBooking::query()
            ->where('customer_id', $referred->id)
            ->where(function ($query): void {
                $query->where('status', 'COMPLETED')
                    ->orWhere('payment_status', 'PAID');
            })
            ->exists();
    }

    private function isSameIdentity(User $referrer, User $referred): bool
    {
        if ((string) $referrer->id === (string) $referred->id) {
            return true;
        }

        $sameEmail = filled($referrer->email)
            && filled($referred->email)
            && mb_strtolower(trim($referrer->email)) === mb_strtolower(trim($referred->email));

        $referrerPhone = preg_replace('/\D/', '', (string) $referrer->phone) ?? '';
        $referredPhone = preg_replace('/\D/', '', (string) $referred->phone) ?? '';
        $samePhone = $referrerPhone !== '' && $referrerPhone === $referredPhone;

        return $sameEmail || $samePhone;
    }

    private function audit(string $action, ReferralConversion $conversion, string $description): void
    {
        try {
            AuditLog::log(
                $action,
                $description.' Conversion ['.$conversion->id.'].',
                $conversion->referred_tenant_id ? (string) $conversion->referred_tenant_id : null,
                'ReferralConversion',
                (string) $conversion->id
            );
        } catch (\Throwable) {
            // Skips must never turn a referral workflow into a 500.
        }
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return (int) $exception->getCode() === 23000
            || str_contains(mb_strtolower($exception->getMessage()), 'unique');
    }
}
