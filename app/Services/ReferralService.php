<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Referral;
use App\Models\ReferralConversion;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReferralService
{
    public function __construct(private readonly AttributionService $attribution) {}

    /** Create or return this user's single referral; ownership cannot be reassigned. */
    public function forUser(User $user): Referral
    {
        return DB::transaction(function () use ($user): Referral {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $referral = Referral::query()->where('user_id', $locked->id)->lockForUpdate()->first();
            if ($referral) {
                return $referral;
            }

            $referral = Referral::create([
                'user_id' => $locked->id,
                'code' => $this->newUniqueCode(),
                'status' => Referral::STATUS_ACTIVE,
                'expires_at' => $this->expirationDate(),
            ]);

            AuditLog::log(
                'REFERRAL_CREATED',
                "Referral [{$referral->code}] created for user [{$locked->id}].",
                $locked->tenant_id,
                'Referral',
                (string) $referral->id
            );

            return $referral;
        });
    }

    public function referralLink(User $user): string
    {
        $referral = $this->forUser($user);
        $route = $user->isCustomer() ? 'customer.register' : 'customer.register';

        return route($route, ['ref' => $referral->code]);
    }

    public function incrementShare(User $user): void
    {
        $referral = $this->forUser($user);
        $referral->increment('share_count');
    }

    public function validateCode(?string $code, ?User $referredUser = null): Referral
    {
        $normalized = $this->attribution->normalizeReferralCode($code);
        if ($normalized === null) {
            $this->reject('REFERRAL_INVALID_CODE', 'Malformed referral code rejected.');
            throw new \InvalidArgumentException('The referral code is invalid.');
        }

        $referral = Referral::query()
            ->with('owner')
            ->whereRaw('UPPER(code) = ?', [$normalized])
            ->first();

        if (! $referral) {
            $this->reject('REFERRAL_INVALID_CODE', 'Unknown referral code rejected.');
            throw new \InvalidArgumentException('The referral code is invalid.');
        }

        if ($referral->status !== Referral::STATUS_ACTIVE) {
            $this->reject('REFERRAL_INACTIVE_CODE', 'Inactive referral code rejected.', (string) $referral->id);
            throw new \InvalidArgumentException('The referral code is no longer active.');
        }

        if ($referral->expires_at && $referral->expires_at->isPast()) {
            $referral->update(['status' => Referral::STATUS_EXPIRED]);
            $this->reject('REFERRAL_EXPIRED_CODE', 'Expired referral code rejected.', (string) $referral->id);
            throw new \InvalidArgumentException('The referral code has expired.');
        }

        $referrer = $referral->owner;
        if (! $referrer || $referrer->status !== 'ACTIVE') {
            $this->reject('REFERRAL_OWNER_INACTIVE', 'Referral owner is inactive.', (string) $referral->id);
            throw new \InvalidArgumentException('The referral code is invalid.');
        }

        if ($referredUser) {
            $this->assertNotSelfReferral($referral, $referredUser);
        }

        return $referral;
    }

    /**
     * Attach a referral to a newly-created user. This method is called inside
     * registration's transaction. Referral failures reject only referral
     * attribution unless $required=true; invalid user-submitted codes are
     * rejected earlier by validateCode().
     */
    public function attributeRegistration(
        User $referredUser,
        ?string $code,
        string $conversionType = 'CUSTOMER_REGISTRATION',
        ?Tenant $tenant = null,
    ): ?ReferralConversion {
        if (trim((string) $code) === '') {
            return null;
        }

        $referral = $this->validateCode($code, $referredUser);

        if (ReferralConversion::query()->where('referred_user_id', $referredUser->id)->exists()) {
            throw new \InvalidArgumentException('This account already has a referral attribution.');
        }

        if (ReferralConversion::query()->where('identity_hash', $this->identityHash($referredUser))->exists()) {
            throw new \InvalidArgumentException('Repeated referral conversion rejected.');
        }

        $attribution = $this->attribution->current($code);

        $conversion = ReferralConversion::create([
            'referral_id' => $referral->id,
            'referred_user_id' => $referredUser->id,
            'referred_tenant_id' => $tenant?->id,
            'conversion_type' => $conversionType,
            'status' => ReferralConversion::STATUS_PENDING,
            'source' => $attribution['source'] ?? 'REFERRAL_LINK',
            'identity_hash' => $this->identityHash($referredUser),
            'attribution' => $attribution,
            'converted_at' => now(),
        ]);

        $referral->update(['last_used_at' => now()]);

        AuditLog::log(
            'REFERRAL_CONVERSION_CREATED',
            "Referral [{$referral->code}] converted by user [{$referredUser->id}].",
            $tenant?->id ?? $referredUser->tenant_id,
            'ReferralConversion',
            (string) $conversion->id
        );

        return $conversion;
    }

    public function markQualified(string $conversionId, int $adminUserId): ReferralConversion
    {
        return DB::transaction(function () use ($conversionId, $adminUserId): ReferralConversion {
            $conversion = ReferralConversion::query()->whereKey($conversionId)->lockForUpdate()->firstOrFail();

            if ($conversion->status === ReferralConversion::STATUS_QUALIFIED) {
                return $conversion;
            }

            if ($conversion->status === ReferralConversion::STATUS_REJECTED || $conversion->status === ReferralConversion::STATUS_REVERSED) {
                throw new \InvalidArgumentException('Rejected or reversed referrals cannot be requalified.');
            }

            $conversion->update([
                'status' => ReferralConversion::STATUS_QUALIFIED,
                'qualified_at' => now(),
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);

            // Reward issuance is gated behind an owner-enabled policy. While
            // disabled this is a no-op and the log text stays identical to the
            // attribution-only behaviour that preceded the feature.
            $reward = (bool) config('referral.rewards_enabled', false)
                ? app(ReferralRewardService::class)->issueForConversion($conversion->fresh(), $adminUserId)
                : null;

            $message = "Referral conversion [{$conversion->id}] marked qualified by admin [{$adminUserId}]";
            $message .= $reward
                ? "; reward [{$reward->id}] issued."
                : ((bool) config('referral.rewards_enabled', false) ? '; no reward issued.' : '; no reward policy is applied.');

            AuditLog::log(
                'REFERRAL_CONVERSION_QUALIFIED',
                $message,
                $conversion->referred_tenant_id,
                'ReferralConversion',
                (string) $conversion->id
            );

            return $conversion->fresh();
        });
    }

    public function rejectConversion(string $conversionId, ?string $reason, int $adminUserId): ReferralConversion
    {
        return DB::transaction(function () use ($conversionId, $reason, $adminUserId): ReferralConversion {
            $conversion = ReferralConversion::query()->whereKey($conversionId)->lockForUpdate()->firstOrFail();

            if ($conversion->status === ReferralConversion::STATUS_REJECTED) {
                return $conversion;
            }

            if ($conversion->status === ReferralConversion::STATUS_QUALIFIED || $conversion->status === ReferralConversion::STATUS_REVERSED) {
                throw new \InvalidArgumentException('Qualified or reversed conversions require a separate correction workflow.');
            }

            $conversion->update([
                'status' => ReferralConversion::STATUS_REJECTED,
                'rejected_at' => now(),
                'rejection_reason' => $reason ? mb_substr(trim($reason), 0, 1000) : null,
            ]);

            AuditLog::log(
                'REFERRAL_CONVERSION_REJECTED',
                "Referral conversion [{$conversion->id}] rejected by admin [{$adminUserId}].",
                $conversion->referred_tenant_id,
                'ReferralConversion',
                (string) $conversion->id
            );

            return $conversion->fresh();
        });
    }

    public function revoke(Referral $referral, ?int $adminUserId = null): void
    {
        DB::transaction(function () use ($referral, $adminUserId): void {
            $locked = Referral::query()->whereKey($referral->id)->lockForUpdate()->firstOrFail();
            $locked->update(['status' => Referral::STATUS_REVOKED]);
            AuditLog::log(
                'REFERRAL_REVOKED',
                "Referral [{$locked->code}] revoked".($adminUserId ? " by admin [{$adminUserId}]" : '').'.',
                $locked->owner?->tenant_id,
                'Referral',
                (string) $locked->id
            );
        });
    }

    public function reactivate(Referral $referral, ?int $adminUserId = null): void
    {
        DB::transaction(function () use ($referral, $adminUserId): void {
            $locked = Referral::query()->whereKey($referral->id)->lockForUpdate()->firstOrFail();

            if ($locked->expires_at && $locked->expires_at->isPast()) {
                throw new \InvalidArgumentException('Expired referrals need a new expiration date.');
            }

            $locked->update(['status' => Referral::STATUS_ACTIVE]);
            AuditLog::log(
                'REFERRAL_REACTIVATED',
                "Referral [{$locked->code}] reactivated".($adminUserId ? " by admin [{$adminUserId}]" : '').'.',
                $locked->owner?->tenant_id,
                'Referral',
                (string) $locked->id
            );
        });
    }

    /** @return array<string, int|float|array<int, array<string, mixed>>> */
    public function statsForUser(User $user): array
    {
        $referral = $this->forUser($user);
        $conversions = ReferralConversion::query()->where('referral_id', $referral->id)->get();

        return [
            'total' => $conversions->count(),
            'pending' => $conversions->where('status', ReferralConversion::STATUS_PENDING)->count(),
            'qualified' => $conversions->where('status', ReferralConversion::STATUS_QUALIFIED)->count(),
            'rejected' => $conversions->where('status', ReferralConversion::STATUS_REJECTED)->count(),
            'reversed' => $conversions->where('status', ReferralConversion::STATUS_REVERSED)->count(),
            'registration' => $conversions->whereIn('conversion_type', ['CUSTOMER_REGISTRATION', 'VENDOR_REGISTRATION'])->count(),
            'recent' => $conversions->sortByDesc('created_at')->take(20)->values()->all(),
        ];
    }

    /** Expire referrals whose explicit expiry passed. No historical conversions are rewritten. */
    public function expireReferrals(): int
    {
        $expired = Referral::query()
            ->where('status', Referral::STATUS_ACTIVE)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($expired as $referral) {
            $referral->update(['status' => Referral::STATUS_EXPIRED]);
            AuditLog::log('REFERRAL_EXPIRED', "Referral [{$referral->code}] expired.", null, 'Referral', (string) $referral->id);
        }

        return $expired->count();
    }

    private function assertNotSelfReferral(Referral $referral, User $referredUser): void
    {
        $referrer = $referral->owner;
        if (! $referrer) {
            throw new \InvalidArgumentException('The referral code is invalid.');
        }

        if ((string) $referrer->id === (string) $referredUser->id) {
            $this->reject('REFERRAL_SELF_REFERRAL_BLOCKED', 'Self-referral blocked.', (string) $referral->id);
            throw new \InvalidArgumentException('Self-referrals are not allowed.');
        }

        $sameEmail = filled($referrer->email)
            && filled($referredUser->email)
            && mb_strtolower(trim($referrer->email)) === mb_strtolower(trim($referredUser->email));
        $samePhone = $this->phoneDigits($referrer->phone) !== ''
            && $this->phoneDigits($referrer->phone) === $this->phoneDigits($referredUser->phone);

        if ($sameEmail || $samePhone) {
            $this->reject('REFERRAL_SELF_REFERRAL_BLOCKED', 'Repeated/self referral identity blocked.', (string) $referral->id);
            throw new \InvalidArgumentException('Self-referrals are not allowed.');
        }
    }

    private function identityHash(User $user): string
    {
        return hash('sha256', mb_strtolower(trim((string) $user->email)));
    }

    private function phoneDigits(?string $phone): string
    {
        return preg_replace('/\D/', '', (string) $phone) ?? '';
    }

    private function newUniqueCode(): string
    {
        do {
            $code = 'RG-'.Str::upper(Str::random(10));
        } while (Referral::query()->where('code', $code)->exists());

        return $code;
    }

    private function expirationDate(): ?Carbon
    {
        $days = (int) config('referral.code_expiration_days', 0);
        if ($days <= 0) {
            return null;
        }

        return now()->addDays($days);
    }

    private function reject(string $action, string $description, ?string $entityId = null): void
    {
        try {
            AuditLog::log($action, $description, null, 'Referral', $entityId);
        } catch (\Throwable) {
            // Audit failures must not leak or turn invalid referral attempts into 500s.
        }
    }
}
