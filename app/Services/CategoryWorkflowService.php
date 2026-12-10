<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ServiceBooking;
use App\Models\Tenant;
use App\Models\User;
use App\Support\CategoryWorkflows;
use App\Support\PermissionMatrix;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Category-specific operations engine for vendor service bookings.
 *
 * Guarantees:
 *  - tenant isolation: a booking can only be operated by staff of its tenant;
 *  - server-side authorization: `service-bookings.update` is re-checked;
 *  - workflow integrity: only a category's configured stages are accepted and
 *    transitions are forward-only (no silent reopening);
 *  - concurrency: the booking row is locked inside a transaction;
 *  - auditability: every transition/assignment writes an append-only event.
 */
class CategoryWorkflowService
{
    public function workflowFor(Tenant $tenant): ?array
    {
        return CategoryWorkflows::for($tenant->vendorCategory?->slug);
    }

    public function transition(ServiceBooking $booking, string $stage, User $actor): ServiceBooking
    {
        $stage = strtoupper(trim($stage));

        return DB::transaction(function () use ($booking, $stage, $actor): ServiceBooking {
            $locked = ServiceBooking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            $tenant = Tenant::query()->findOrFail($locked->tenant_id);

            $this->assertCanOperate($tenant, $actor);

            $workflow = $this->workflowFor($tenant);
            if (! $workflow) {
                throw new \InvalidArgumentException('This business category has no operational workflow (halls use the hall ERP).');
            }

            $stages = $workflow['stages'];
            if (! in_array($stage, $stages, true)) {
                throw new \InvalidArgumentException('Unknown workflow stage for this category.');
            }

            $current = $locked->workflow_stage ?: $stages[0];
            $currentIndex = array_search($current, $stages, true);
            $targetIndex = array_search($stage, $stages, true);

            if ($currentIndex === false) {
                // Unknown historical value: allow setting a valid stage once.
                $currentIndex = -1;
            }

            if ($targetIndex <= $currentIndex) {
                throw new \InvalidArgumentException('Workflow stages can only move forward.');
            }

            $locked->update(['workflow_stage' => $stage]);

            AuditLog::log(
                'CATEGORY_WORKFLOW_TRANSITION',
                "Booking [{$locked->booking_reference}] moved from [{$current}] to [{$stage}] by user [{$actor->id}] ({$tenant->vendorCategory?->name}).",
                $tenant->id,
                'ServiceBooking',
                (string) $locked->id
            );

            return $locked->fresh();
        });
    }

    public function assign(ServiceBooking $booking, ?int $assignedUserId, User $actor): ServiceBooking
    {
        return DB::transaction(function () use ($booking, $assignedUserId, $actor): ServiceBooking {
            $locked = ServiceBooking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            $tenant = Tenant::query()->findOrFail($locked->tenant_id);

            $this->assertCanOperate($tenant, $actor);

            if ($assignedUserId !== null) {
                $assignee = User::query()->findOrFail($assignedUserId);

                if ((string) $assignee->tenant_id !== (string) $tenant->id) {
                    throw new \InvalidArgumentException('Only staff of this business can be assigned.');
                }
            }

            $locked->update(['assigned_user_id' => $assignedUserId]);

            AuditLog::log(
                'CATEGORY_WORKFLOW_ASSIGNED',
                "Booking [{$locked->booking_reference}] assigned to user [".($assignedUserId ?? 'none')."] by [{$actor->id}].",
                $tenant->id,
                'ServiceBooking',
                (string) $locked->id
            );

            return $locked->fresh();
        });
    }

    public function schedule(ServiceBooking $booking, ?string $scheduledAt, User $actor): ServiceBooking
    {
        return DB::transaction(function () use ($booking, $scheduledAt, $actor): ServiceBooking {
            $locked = ServiceBooking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            $tenant = Tenant::query()->findOrFail($locked->tenant_id);

            $this->assertCanOperate($tenant, $actor);

            $value = ($scheduledAt === null || trim($scheduledAt) === '') ? null : Carbon::parse($scheduledAt);
            $locked->update(['scheduled_at' => $value]);

            AuditLog::log(
                'CATEGORY_WORKFLOW_SCHEDULED',
                "Booking [{$locked->booking_reference}] scheduled at [".($value?->toDateTimeString() ?? 'cleared')."] by [{$actor->id}].",
                $tenant->id,
                'ServiceBooking',
                (string) $locked->id
            );

            return $locked->fresh();
        });
    }

    private function assertCanOperate(Tenant $tenant, User $actor): void
    {
        $sameTenant = (string) $actor->tenant_id === (string) $tenant->id;

        if (! $sameTenant && ! $actor->isSuperAdmin()) {
            abort(403, 'Cross-tenant access denied.');
        }

        if (! $actor->isSuperAdmin() && ! PermissionMatrix::userCan($actor, 'service-bookings.update')) {
            abort(403, 'Missing permission: service-bookings.update');
        }
    }
}
