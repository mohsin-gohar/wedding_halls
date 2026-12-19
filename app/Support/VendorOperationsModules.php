<?php

namespace App\Support;

use App\Models\User;

class VendorOperationsModules
{
    /** @return array{route: string, label: string}|null */
    public static function navigation(?User $user): ?array
    {
        if (! $user || $user->status !== 'ACTIVE' || $user->isCustomer() || ! PermissionMatrix::userCan($user, 'service-bookings.view')) {
            return null;
        }

        $tenant = $user->tenant;
        if (! $tenant?->is_active || TenantAccess::isLocked($tenant)) {
            return null;
        }

        return match ($tenant->vendorCategory?->slug) {
            'transport' => ! $user->isBranchScoped() ? ['route' => 'vendor.fleet', 'label' => 'Fleet & Dispatch'] : null,
            'travel-hospitality' => ! $user->isBranchScoped() ? ['route' => 'vendor.room-inventory', 'label' => 'Room Inventory'] : null,
            'clothing-fashion' => ['route' => 'vendor.measurement-templates', 'label' => 'Measurement Templates'],
            default => null,
        };
    }
}
