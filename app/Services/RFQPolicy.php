<?php

namespace App\Services;

use App\Models\RFQ;
use App\Models\RFQBid;
use App\Models\Tenant;
use App\Models\User;

/**
 * Domain rules for the RFQ lifecycle used by RFQService.
 *
 * Ownership is always `rfqs.client_id` (the requesting customer). Vendor
 * participation is expressed through `rfq_targets.tenant_id` or the RFQ's
 * own tenant; category membership alone is never an invitation.
 */
class RFQPolicy
{
    /** A vendor business can receive quotation requests only while active and subscribed. */
    public function canCreateRFQ(Tenant $tenant): bool
    {
        return (bool) $tenant->is_active && $tenant->isSubscriptionActive();
    }

    /** The requesting customer (or platform admin) may view the RFQ. */
    public function canViewRFQ(User $actor, RFQ $rfq): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ((string) $rfq->client_id === (string) $actor->id) {
            return true;
        }

        if ($actor->tenant_id) {
            return (string) $rfq->tenant_id === (string) $actor->tenant_id
                || $rfq->targets()->where('tenant_id', $actor->tenant_id)->exists();
        }

        return false;
    }

    /** A targeted vendor (or the owning tenant) may bid while the RFQ is open. */
    public function canSubmitBid(User $vendor, RFQ $rfq): bool
    {
        if (! $rfq->isOpen()) {
            return false;
        }

        if (! $vendor->tenant_id) {
            return false;
        }

        return (string) $rfq->tenant_id === (string) $vendor->tenant_id
            || $rfq->targets()->where('tenant_id', $vendor->tenant_id)->exists();
    }

    /** Only the bid owner may revise, and only while it is pending. */
    public function canReviseBid(User $vendor, RFQBid $bid): bool
    {
        return (string) $bid->vendor_id === (string) $vendor->id && $bid->isPending();
    }

    /** Only the requesting customer (or platform admin) may accept/reject a bid. */
    public function canAcceptBid(User $actor, RFQ $rfq): bool
    {
        return $actor->isSuperAdmin() || (string) $rfq->client_id === (string) $actor->id;
    }

    /** Only the requesting customer (or platform admin) may award. */
    public function canAwardBid(User $actor, RFQ $rfq): bool
    {
        return $actor->isSuperAdmin() || (string) $rfq->client_id === (string) $actor->id;
    }

    /** Only the requesting customer (or platform admin) may cancel a non-awarded RFQ. */
    public function canCancelRFQ(RFQ $rfq, User $actor): bool
    {
        if ($rfq->isAwarded() || $rfq->isCancelled()) {
            return false;
        }

        return $actor->isSuperAdmin() || (string) $rfq->client_id === (string) $actor->id;
    }

    /** Is a bid within the RFQ budget range, when the range is numeric? */
    public function isWithinBudget(RFQ $rfq, RFQBid $bid): bool
    {
        $numbers = [];
        if (preg_match_all('/\d[\d,]*/', (string) $rfq->budget_range, $matches)) {
            $numbers = array_map(
                static fn (string $value): float => (float) str_replace(',', '', $value),
                $matches[0]
            );
        }

        if ($numbers === []) {
            return true;
        }

        $min = $numbers[0];
        $max = $numbers[1] ?? null;
        $amount = (float) $bid->bid_amount;

        if ($amount < $min) {
            return false;
        }

        return $max === null || $amount <= $max;
    }
}
