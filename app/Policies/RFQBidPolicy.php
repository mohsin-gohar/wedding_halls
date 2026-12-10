<?php

namespace App\Policies;

use App\Models\RFQBid;
use App\Models\User;

class RFQBidPolicy
{
    public function view(User $user, RFQBid $bid): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isCustomer()) {
            return (string) $bid->rfq?->client_id === (string) $user->id;
        }

        // Vendor staff of the bidding business (tenant-scoped, never by user id alone).
        $bidVendorTenant = $bid->vendor?->tenant_id;

        return $user->tenant_id
            && $bidVendorTenant
            && (string) $user->tenant_id === (string) $bidVendorTenant;
    }

    public function create(User $user): bool
    {
        return $user->tenant_id !== null || $user->isSuperAdmin();
    }

    public function update(User $user, RFQBid $bid): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        $bidVendorTenant = $bid->vendor?->tenant_id;

        return $user->tenant_id
            && $bidVendorTenant
            && (string) $user->tenant_id === (string) $bidVendorTenant
            && $bid->isPending();
    }
}
