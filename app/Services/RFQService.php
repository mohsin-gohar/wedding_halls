<?php

namespace App\Services;

use App\Exceptions\ServiceBookingException;
use App\Models\AuditLog;
use App\Models\RFQ;
use App\Models\RFQBid;
use App\Models\RfqTarget;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use Illuminate\Support\Facades\DB;

/**
 * RFQ lifecycle service (canonical stack).
 *
 * Every transition is transactional and row-locked on the RFQ, so two
 * concurrent awards (or a revision racing an award) cannot both succeed.
 * Status values are the uppercase canonical set on App\Models\RFQ.
 */
class RFQService
{
    public function __construct(protected RFQPolicy $policy) {}

    /** Create a quotation request for a vendor business. */
    public function createRFQ(
        User $requester,
        int $vendorCategoryId,
        string $title,
        array $attributes = []
    ): RFQ {
        $category = VendorCategory::query()
            ->whereKey($vendorCategoryId)
            ->where('is_active', true)
            ->first();

        if (! $category) {
            throw new \InvalidArgumentException('The selected vendor category is not available.');
        }

        $tenantId = $attributes['tenant_id'] ?? $requester->tenant_id;
        $extraTargetIds = array_values(array_unique(array_filter(
            array_map('strval', (array) ($attributes['target_tenant_ids'] ?? []))
        )));

        if (! $tenantId && $extraTargetIds !== []) {
            $tenantId = $extraTargetIds[0];
        }

        if (! $tenantId) {
            throw new \InvalidArgumentException('A vendor business is required for a quotation request.');
        }

        $tenant = Tenant::query()->findOrFail($tenantId);

        // Every target (primary and additional) passes the same eligibility
        // checks; validating only the first vendor is not acceptable.
        $this->assertEligibleTarget($requester, $category, $tenantId);

        return DB::transaction(function () use ($requester, $category, $tenant, $title, $attributes, $extraTargetIds): RFQ {
            $budgetMin = $attributes['budget_min'] ?? null;
            $budgetMax = $attributes['budget_max'] ?? null;
            $budgetRange = $attributes['budget_range'] ?? null;

            if ($budgetRange === null && ($budgetMin !== null || $budgetMax !== null)) {
                $budgetRange = trim(
                    ($budgetMin !== null ? 'PKR '.number_format((float) $budgetMin) : 'Any')
                    .' - '
                    .($budgetMax !== null ? 'PKR '.number_format((float) $budgetMax) : 'Any')
                );
            }

            $rfq = RFQ::create([
                'client_id' => $requester->id,
                'tenant_id' => $tenant->id,
                'vendor_category_id' => $category->id,
                'title' => $title,
                'event_date' => $attributes['event_date'] ?? null,
                'city' => $attributes['city'] ?? $tenant->city,
                'guest_count' => $attributes['guest_count'] ?? null,
                'budget_range' => $budgetRange ?? 'Not specified',
                'requirements' => $attributes['requirements'] ?? 'Quotation request.',
                'status' => RFQ::STATUS_OPEN,
                'response_deadline_days' => $attributes['response_deadline_days'] ?? 7,
                'preferences' => array_merge(
                    ['event_type' => $attributes['event_type'] ?? null],
                    (array) ($attributes['preferences'] ?? [])
                ),
            ]);

            RfqTarget::firstOrCreate([
                'rfq_id' => $rfq->id,
                'tenant_id' => $tenant->id,
            ]);

            // Additional invited vendor businesses (multi-vendor request).
            foreach ($extraTargetIds as $extraTenantId) {
                if ((string) $extraTenantId === (string) $tenant->id) {
                    continue;
                }

                $this->assertEligibleTarget($requester, $category, $extraTenantId);

                RfqTarget::firstOrCreate([
                    'rfq_id' => $rfq->id,
                    'tenant_id' => $extraTenantId,
                ]);
            }

            // Notify each targeted business (best effort; never rolls back the request).
            try {
                $notification = app(NotificationService::class);
                $targets = RfqTarget::query()->where('rfq_id', $rfq->id)->pluck('tenant_id');

                foreach ($targets as $targetTenantId) {
                    $recipients = User::query()
                        ->where('tenant_id', $targetTenantId)
                        ->whereNotIn('role', ['ROLE_CUSTOMER'])
                        ->where('status', 'ACTIVE')
                        ->pluck('id');

                    foreach ($recipients as $recipientId) {
                        $notification->send(
                            (string) $recipientId,
                            'RFQ_RECEIVED',
                            'New quotation request',
                            "A customer requested a quotation for [{$title}]. Review it on your quotes board.",
                            (string) $targetTenantId
                        );
                    }
                }
            } catch (\Throwable $exception) {
                // Notification transport failures must not break the request.
            }

            $this->audit('RFQ_CREATED', "Quotation request [{$rfq->title}] created for vendor [{$tenant->name}].", $tenant->id, (string) $rfq->id);

            return $rfq;
        });
    }

    /** Publish a draft RFQ (DRAFT -> OPEN). Already-open requests are a no-op. */
    public function publishRFQ(RFQ $rfq): bool
    {
        return DB::transaction(function () use ($rfq): bool {
            $locked = RFQ::query()->whereKey($rfq->id)->lockForUpdate()->firstOrFail();

            if ($locked->isOpen()) {
                return true;
            }

            if (! $locked->isDraft()) {
                return false;
            }

            $locked->update(['status' => RFQ::STATUS_OPEN]);
            $this->audit('RFQ_PUBLISHED', "Quotation request [{$locked->title}] published.", $locked->tenant_id, (string) $locked->id);

            return true;
        });
    }

    /** Invite vendor businesses (accepts vendor user ids or tenant ids). */
    public function inviteVendors(RFQ $rfq, array $vendorIds): bool
    {
        return DB::transaction(function () use ($rfq, $vendorIds): bool {
            $locked = RFQ::query()->whereKey($rfq->id)->lockForUpdate()->firstOrFail();

            if ($locked->isClosed()) {
                return false;
            }

            foreach ($vendorIds as $vendorId) {
                $tenantId = Tenant::query()->whereKey($vendorId)->exists()
                    ? $vendorId
                    : User::query()->whereKey($vendorId)->value('tenant_id');

                if (! $tenantId) {
                    continue;
                }

                RfqTarget::firstOrCreate([
                    'rfq_id' => $locked->id,
                    'tenant_id' => $tenantId,
                ]);
            }

            return true;
        });
    }

    /** Submit the first pending bid for a vendor. */
    public function submitBid(RFQ $rfq, User $vendor, float $amount, string $proposal): RFQBid
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Bid amount must be greater than zero.');
        }

        $proposal = trim($proposal);
        if ($proposal === '') {
            throw new \InvalidArgumentException('A bid proposal is required.');
        }

        return DB::transaction(function () use ($rfq, $vendor, $amount, $proposal): RFQBid {
            $locked = RFQ::query()->whereKey($rfq->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen() || $locked->isExpired()) {
                throw ServiceBookingException::notAwardable('This quotation request is not open for bids.');
            }

            if (! $this->policy->canSubmitBid($vendor, $locked)) {
                throw ServiceBookingException::invalidState('You are not invited to bid on this quotation request.');
            }

            $existing = RFQBid::query()
                ->where('rfq_id', $locked->id)
                ->where('vendor_id', $vendor->id)
                ->whereIn('status', ['PENDING', 'ACCEPTED', 'AWARDED'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                throw ServiceBookingException::invalidState('You already have an active bid on this request; revise it instead.');
            }

            $bid = RFQBid::create([
                'rfq_id' => $locked->id,
                'vendor_id' => $vendor->id,
                'bid_amount' => $amount,
                'proposal' => $proposal,
                'status' => 'PENDING',
            ]);

            $this->audit('RFQ_BID_SUBMITTED', 'Bid of PKR '.number_format($amount, 2)." submitted on quotation request [{$locked->title}].", $locked->tenant_id, (string) $bid->id);

            return $bid;
        });
    }

    /** Revise own pending bid (amount and/or proposal). */
    public function reviseBid(RFQBid $bid, User $vendor, ?float $newAmount = null, ?string $newProposal = null): bool
    {
        return DB::transaction(function () use ($bid, $vendor, $newAmount, $newProposal): bool {
            $locked = RFQBid::query()->whereKey($bid->id)->lockForUpdate()->firstOrFail();

            if (! $this->policy->canReviseBid($vendor, $locked)) {
                return false;
            }

            $rfq = RFQ::query()->whereKey($locked->rfq_id)->lockForUpdate()->first();
            if (! $rfq || ! $rfq->isOpen()) {
                return false;
            }

            $payload = [];
            if ($newAmount !== null && round($newAmount, 2) > 0) {
                $payload['bid_amount'] = round($newAmount, 2);
            }
            if ($newProposal !== null && trim($newProposal) !== '') {
                $payload['proposal'] = trim($newProposal);
            }

            if ($payload !== []) {
                $locked->update($payload);
                $this->audit('RFQ_BID_REVISED', "Bid [{$locked->id}] revised.", $rfq->tenant_id, (string) $locked->id);
            }

            return true;
        });
    }

    /** Customer accepts a pending bid (intent, RFQ stays open until award). */
    public function acceptBid(RFQBid $bid, User $actor): bool
    {
        return DB::transaction(function () use ($bid, $actor): bool {
            $rfq = RFQ::query()->whereKey($bid->rfq_id)->lockForUpdate()->first();
            $locked = RFQBid::query()->whereKey($bid->id)->lockForUpdate()->first();

            if (! $rfq || ! $locked || ! $rfq->isOpen()) {
                return false;
            }

            if (! $this->policy->canAcceptBid($actor, $rfq)) {
                return false;
            }

            if (! $locked->isPending()) {
                return false;
            }

            $locked->update(['status' => 'ACCEPTED']);

            return true;
        });
    }

    /** Customer rejects a pending or accepted bid. Awarded bids cannot be rejected. */
    public function rejectBid(RFQBid $bid, User $actor): bool
    {
        return DB::transaction(function () use ($bid, $actor): bool {
            $rfq = RFQ::query()->whereKey($bid->rfq_id)->lockForUpdate()->first();
            $locked = RFQBid::query()->whereKey($bid->id)->lockForUpdate()->first();

            if (! $rfq || ! $locked) {
                return false;
            }

            if (! $this->policy->canAcceptBid($actor, $rfq)) {
                return false;
            }

            if (! in_array($locked->status, ['PENDING', 'ACCEPTED'], true)) {
                return false;
            }

            $locked->update(['status' => 'REJECTED']);

            return true;
        });
    }

    /**
     * Award a bid. Exactly one bid per RFQ can ever be awarded: the RFQ row is
     * the mutex and `awarded_bid_id` is persisted as the award record.
     */
    public function awardBid(RFQBid $bid, User $actor): bool
    {
        return DB::transaction(function () use ($bid, $actor): bool {
            $rfq = RFQ::query()->whereKey($bid->rfq_id)->lockForUpdate()->first();
            $locked = RFQBid::query()->whereKey($bid->id)->lockForUpdate()->first();

            if (! $rfq || ! $locked) {
                return false;
            }

            if (! $this->policy->canAwardBid($actor, $rfq)) {
                return false;
            }

            if (! $rfq->isOpen() || $rfq->awarded_bid_id !== null) {
                return false;
            }

            if (! in_array($locked->status, ['PENDING', 'ACCEPTED'], true)) {
                return false;
            }

            $rfq->update([
                'status' => RFQ::STATUS_AWARDED,
                'awarded_bid_id' => $locked->id,
            ]);

            $locked->update(['status' => 'AWARDED']);

            RFQBid::query()
                ->where('rfq_id', $rfq->id)
                ->where('id', '!=', $locked->id)
                ->whereIn('status', ['PENDING', 'ACCEPTED'])
                ->update(['status' => 'REJECTED']);

            $this->audit('RFQ_AWARDED', "Quotation request [{$rfq->title}] awarded to bid [{$locked->id}] by user [{$actor->id}].", $rfq->tenant_id, (string) $rfq->id);

            return true;
        });
    }

    /** Customer (or Super Admin) cancels an open/draft RFQ. */
    public function cancelRFQ(RFQ $rfq, User $actor): bool
    {
        return DB::transaction(function () use ($rfq, $actor): bool {
            $locked = RFQ::query()->whereKey($rfq->id)->lockForUpdate()->firstOrFail();

            if (! $this->policy->canCancelRFQ($locked, $actor)) {
                return false;
            }

            if ($locked->isAwarded() || $locked->isCancelled()) {
                return false;
            }

            $locked->update(['status' => RFQ::STATUS_CANCELLED]);

            RFQBid::query()
                ->where('rfq_id', $locked->id)
                ->whereIn('status', ['PENDING', 'ACCEPTED'])
                ->update(['status' => 'REJECTED']);

            $this->audit('RFQ_CANCELLED', "Quotation request [{$locked->title}] cancelled by user [{$actor->id}].", $locked->tenant_id, (string) $locked->id);

            return true;
        });
    }

    private function audit(string $action, string $description, ?string $tenantId, string $entityId): void
    {
        AuditLog::log($action, $description, $tenantId, 'RFQ', $entityId);
    }

    /**
     * Independent eligibility gate for every RFQ target:
     * exists, active + marketplace-visible + subscription-eligible,
     * matching the requested category, and never the requester's own business.
     */
    private function assertEligibleTarget(User $requester, VendorCategory $category, string $tenantId): void
    {
        $target = Tenant::query()->marketplaceVisible()->whereKey($tenantId)->first();

        if (! $target) {
            throw new \InvalidArgumentException('One of the selected vendors is not active, visible or eligible for quotation requests.');
        }

        if ((string) $target->vendor_category_id !== (string) $category->id) {
            throw new \InvalidArgumentException('A selected vendor does not offer the requested service category.');
        }

        if ($requester->tenant_id !== null && (string) $target->id === (string) $requester->tenant_id) {
            throw new \InvalidArgumentException('You cannot request a quotation from your own business.');
        }
    }
}
