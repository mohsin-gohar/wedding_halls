<?php

namespace App\Http\Controllers;

use App\Models\Hall;
use App\Models\ListingInquiry;
use App\Models\User;
use App\Services\Experimental\D1InquiryPermission;
use App\Support\PermissionMatrix;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ListingInquiryInboxController
{
    public static function canAccess(?User $user): bool
    {
        // Hall records do not map to vendor locations. Until that mapping
        // exists, branch-restricted staff cannot see tenant-wide lead details.
        return $user && $user->isVendorStaff() && $user->status === 'ACTIVE'
            && ! $user->isBranchScoped() && PermissionMatrix::userCan($user, 'leads.view');
    }

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless(self::canAccess($user), 403);

        $halls = Hall::query()->where('tenant_id', $user->tenant_id)->orderBy('name')->get(['id', 'name']);
        $hallId = $request->query('hall');
        $hallId = $hallId === '' ? null : $hallId;
        abort_unless($hallId === null || (is_string($hallId) && $halls->contains('id', $hallId)), 404);

        // Optional additional D1 QA decision, only after native resource scope.
        app(D1InquiryPermission::class)->enforce($request, $user);

        $inquiries = ListingInquiry::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereHas('hall', fn ($query) => $query->where('tenant_id', $user->tenant_id))
            ->with('hall:id,name')
            ->when($hallId !== null, fn ($query) => $query->where('hall_id', $hallId))
            ->latest()->orderByDesc('id')
            ->paginate(20)->withQueryString();

        return response()->view('vendor.listing-inquiries', compact('halls', 'hallId', 'inquiries'))
            ->header('Cache-Control', 'private, no-store');
    }
}
