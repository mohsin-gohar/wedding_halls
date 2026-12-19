<?php

namespace App\Support;

use App\Models\User;

class RoomInventoryAccess
{
    public static function canView(?User $user): bool
    {
        if (! $user || ! $user->tenant_id || $user->status !== 'ACTIVE' || $user->isCustomer() || $user->isBranchScoped()) {
            return false;
        }

        $tenant = $user->tenant;

        return $tenant !== null
            && $tenant->is_active
            && $tenant->vendorCategory?->slug === 'travel-hospitality'
            && ! TenantAccess::isLocked($tenant)
            && PermissionMatrix::userCan($user, 'service-bookings.view');
    }

    public static function canManage(?User $user): bool
    {
        return self::canView($user) && PermissionMatrix::userCan($user, 'service-bookings.update');
    }
}
