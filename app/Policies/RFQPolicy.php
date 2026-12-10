<?php

namespace App\Policies;

use App\Models\RFQ;
use App\Models\User;
use App\Support\PermissionMatrix;

class RFQPolicy
{
    public function view(User $user, RFQ $rfq): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isCustomer()) {
            return (string) $rfq->client_id === (string) $user->id;
        }

        // Vendor staff may view an RFQ addressed to their business or targeting it.
        $tenantId = $user->tenant_id;

        return $tenantId
            && ((string) $rfq->tenant_id === (string) $tenantId
                || $rfq->targets()->where('tenant_id', $tenantId)->exists());
    }

    public function create(User $user): bool
    {
        return $user->isCustomer() || $user->isSuperAdmin();
    }

    public function bid(User $user, RFQ $rfq): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        $tenantId = $user->tenant_id;

        if (! $tenantId || ! PermissionMatrix::userCan($user, 'rfq.bid')) {
            return false;
        }

        // A vendor may respond only to its own RFQ or one explicitly targeted
        // to its tenant. Category membership alone is not an invitation.
        return (string) $rfq->tenant_id === (string) $tenantId
            || $rfq->targets()->where('tenant_id', $tenantId)->exists();
    }

    public function award(User $user, RFQ $rfq): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isCustomer() && (string) $rfq->client_id === (string) $user->id;
    }

    public function close(User $user, RFQ $rfq): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isCustomer() && (string) $rfq->client_id === (string) $user->id;
    }
}
