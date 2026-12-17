<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ServiceBooking;
use App\Models\ServiceBookingOperationRecord;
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

    /**
     * Persist a category-specific operational record for a booking.
     *
     * @param  array<string, mixed>  $payload
     */
    public function addRecord(ServiceBooking $booking, array $payload, User $actor): ServiceBookingOperationRecord
    {
        return DB::transaction(function () use ($booking, $payload, $actor): ServiceBookingOperationRecord {
            $locked = ServiceBooking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            $tenant = Tenant::query()->with('vendorCategory')->findOrFail($locked->tenant_id);

            $this->assertCanOperate($tenant, $actor);

            $categorySlug = $tenant->vendorCategory?->slug;
            $workflow = $this->workflowFor($tenant);

            if (! $workflow || $categorySlug === null) {
                throw new \InvalidArgumentException('This business category has no operational workflow (halls use the hall ERP).');
            }

            $type = trim((string) ($payload['record_type'] ?? ''));
            $allowed = CategoryWorkflows::recordTypeKeys($categorySlug);

            if ($type === '' || ! in_array($type, $allowed, true)) {
                throw new \InvalidArgumentException('Unknown operational record type for this category.');
            }

            $title = trim((string) ($payload['title'] ?? ''));
            if ($title === '') {
                throw new \InvalidArgumentException('Record title is required.');
            }

            $meta = $this->sanitizeMeta($payload['meta'] ?? []);
            $scheduledAt = $this->nullableDate($payload['scheduled_at'] ?? null);
            $assignedUserId = $this->nullableAssignee($payload['assigned_user_id'] ?? null, $tenant);

            $record = ServiceBookingOperationRecord::create([
                'tenant_id' => $tenant->id,
                'service_booking_id' => $locked->id,
                'category_slug' => $categorySlug,
                'record_type' => $type,
                'title' => $title,
                'status' => trim((string) ($payload['status'] ?? 'open')) ?: 'open',
                'scheduled_at' => $scheduledAt,
                'assigned_user_id' => $assignedUserId,
                'meta' => $meta,
                'notes' => $this->nullableString($payload['notes'] ?? null),
                'created_by' => $actor->id,
            ]);

            AuditLog::log(
                'CATEGORY_OPERATION_RECORD_CREATED',
                "Operation record [{$record->record_type}] '{$record->title}' created for booking [{$locked->booking_reference}] by user [{$actor->id}].",
                $tenant->id,
                'ServiceBookingOperationRecord',
                (string) $record->id
            );

            return $record;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updateRecord(ServiceBookingOperationRecord $record, array $payload, User $actor): ServiceBookingOperationRecord
    {
        return DB::transaction(function () use ($record, $payload, $actor): ServiceBookingOperationRecord {
            $locked = ServiceBookingOperationRecord::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $booking = ServiceBooking::query()->whereKey($locked->service_booking_id)->lockForUpdate()->firstOrFail();
            $tenant = Tenant::query()->findOrFail($locked->tenant_id);

            $this->assertCanOperate($tenant, $actor);

            if ((string) $booking->tenant_id !== (string) $tenant->id) {
                abort(403, 'Cross-tenant access denied.');
            }

            $updates = [];

            if (array_key_exists('title', $payload)) {
                $title = trim((string) $payload['title']);
                if ($title === '') {
                    throw new \InvalidArgumentException('Record title is required.');
                }
                $updates['title'] = $title;
            }

            if (array_key_exists('status', $payload)) {
                $updates['status'] = trim((string) $payload['status']) ?: $locked->status;
            }

            if (array_key_exists('scheduled_at', $payload)) {
                $updates['scheduled_at'] = $this->nullableDate($payload['scheduled_at']);
            }

            if (array_key_exists('assigned_user_id', $payload)) {
                $updates['assigned_user_id'] = $this->nullableAssignee($payload['assigned_user_id'], $tenant);
            }

            if (array_key_exists('meta', $payload)) {
                $updates['meta'] = $this->sanitizeMeta($payload['meta']);
            }

            if (array_key_exists('notes', $payload)) {
                $updates['notes'] = $this->nullableString($payload['notes']);
            }

            if ($updates !== []) {
                $locked->update($updates);

                AuditLog::log(
                    'CATEGORY_OPERATION_RECORD_UPDATED',
                    "Operation record [{$locked->record_type}] '{$locked->title}' updated for booking [{$booking->booking_reference}] by user [{$actor->id}].",
                    $tenant->id,
                    'ServiceBookingOperationRecord',
                    (string) $locked->id
                );
            }

            return $locked->fresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function sanitizeMeta(mixed $meta): array
    {
        if (! is_array($meta)) {
            return [];
        }

        $clean = [];

        foreach ($meta as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            if (is_scalar($value) || $value === null) {
                $clean[$key] = is_string($value) ? trim($value) : $value;
            }
        }

        return $clean;
    }

    private function nullableDate(mixed $value): ?Carbon
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return Carbon::parse((string) $value);
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableAssignee(mixed $value, Tenant $tenant): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $assignee = User::query()->findOrFail((int) $value);

        if ((string) $assignee->tenant_id !== (string) $tenant->id) {
            throw new \InvalidArgumentException('Only staff of this business can be assigned.');
        }

        return (int) $assignee->id;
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
