<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CommissionCollection;
use App\Models\ServiceBooking;
use App\Support\CashOnlyPayments;
use Illuminate\Support\Facades\DB;

/**
 * Actual platform-commission cash reconciliation. Commission EARNED is
 * accrued on successful bookings; commission COLLECTED only counts cash that
 * authorized platform finance staff have verified was physically received.
 * CASH-ONLY. No invoice, pending submission or wallet entry is treated as
 * collected income.
 */
class CommissionCollectionService
{
    /** Record a claimed commission cash receipt; stays PENDING until verified. */
    public function record(
        string $tenantId,
        float $amount,
        ?string $transactionReference = null,
        ?string $notes = null,
        ?int $recordedByUserId = null,
        ?string $serviceBookingId = null,
        string $paymentMethod = CashOnlyPayments::CASH,
    ): CommissionCollection {
        CashOnlyPayments::assert($paymentMethod, 'commission collections');

        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Commission collection amount must be greater than zero.');
        }

        return DB::transaction(function () use ($tenantId, $amount, $transactionReference, $notes, $recordedByUserId, $serviceBookingId, $paymentMethod): CommissionCollection {
            $reference = $this->normalizeReference($transactionReference);

            // Reference replays never create duplicate revenue. An exact replay
            // returns the canonical row; a reused reference with a different
            // amount (or one tied to a rejected/reversed receipt) is a
            // controlled conflict instead of silently returning wrong data.
            if ($reference !== null) {
                $existing = CommissionCollection::query()
                    ->where('tenant_id', $tenantId)
                    ->where('transaction_reference', $reference)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    if (abs((float) $existing->amount - $amount) > 0.009) {
                        throw new \InvalidArgumentException('This commission reference is already recorded with a different amount.');
                    }

                    $existingBookingId = $existing->service_booking_id === null ? '' : (string) $existing->service_booking_id;
                    $incomingBookingId = $serviceBookingId === null ? '' : (string) $serviceBookingId;
                    if ($existingBookingId !== $incomingBookingId) {
                        throw new \InvalidArgumentException('This commission reference is already linked to incompatible booking details.');
                    }

                    if (strtoupper((string) $existing->payment_method) !== strtoupper($paymentMethod)) {
                        throw new \InvalidArgumentException('This commission reference is already recorded with incompatible payment details.');
                    }

                    if (in_array($existing->status, [CommissionCollection::STATUS_REJECTED, CommissionCollection::STATUS_REVERSED], true)) {
                        throw new \InvalidArgumentException('This commission reference belongs to a rejected or reversed receipt; use a new reference.');
                    }

                    return $existing;
                }
            }

            if ($serviceBookingId !== null && $serviceBookingId !== '') {
                $bookingBelongsToTenant = ServiceBooking::query()
                    ->whereKey($serviceBookingId)
                    ->where('tenant_id', $tenantId)
                    ->exists();

                if (! $bookingBelongsToTenant) {
                    throw new \InvalidArgumentException('The linked service booking does not belong to this commission tenant.');
                }
            }

            $collection = CommissionCollection::create([
                'tenant_id' => $tenantId,
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'transaction_reference' => $reference,
                'status' => CommissionCollection::STATUS_PENDING,
                'recorded_by_user_id' => $recordedByUserId,
                'service_booking_id' => $serviceBookingId,
                'notes' => $notes,
            ]);

            AuditLog::log(
                'COMMISSION_COLLECTION_RECORDED',
                'Commission cash receipt of PKR '.number_format($amount, 2).' recorded as PENDING verification.',
                $tenantId,
                'CommissionCollection',
                (string) $collection->id
            );

            return $collection;
        });
    }

    /** Verify that physical cash was actually received. PENDING → VERIFIED. */
    public function verify(string $id, int $verifiedByUserId): CommissionCollection
    {
        return DB::transaction(function () use ($id, $verifiedByUserId): CommissionCollection {
            $collection = CommissionCollection::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($collection->status === CommissionCollection::STATUS_VERIFIED) {
                return $collection; // idempotent replay
            }

            if ($collection->status !== CommissionCollection::STATUS_PENDING) {
                throw new \InvalidArgumentException('Only pending commission collections can be verified.');
            }

            $collection->update([
                'status' => CommissionCollection::STATUS_VERIFIED,
                'verified_by_user_id' => $verifiedByUserId,
                'verified_at' => now(),
                'rejected_at' => null,
                'rejection_reason' => null,
            ]);

            AuditLog::log(
                'COMMISSION_COLLECTION_VERIFIED',
                'Commission cash receipt of PKR '.number_format((float) $collection->amount, 2).' verified as physically received.',
                (string) $collection->tenant_id,
                'CommissionCollection',
                (string) $collection->id
            );

            return $collection->fresh();
        });
    }

    public function reject(string $id, int $rejectedByUserId, ?string $reason = null): CommissionCollection
    {
        return DB::transaction(function () use ($id, $rejectedByUserId, $reason): CommissionCollection {
            $collection = CommissionCollection::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($collection->status === CommissionCollection::STATUS_REJECTED) {
                return $collection;
            }

            if ($collection->status === CommissionCollection::STATUS_VERIFIED) {
                throw new \InvalidArgumentException('Verified commission collections cannot be rejected; record a correction.');
            }

            $collection->update([
                'status' => CommissionCollection::STATUS_REJECTED,
                'verified_by_user_id' => $rejectedByUserId,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ]);

            AuditLog::log(
                'COMMISSION_COLLECTION_REJECTED',
                'Commission cash receipt of PKR '.number_format((float) $collection->amount, 2).' rejected'.($reason ? ": {$reason}" : '.'),
                (string) $collection->tenant_id,
                'CommissionCollection',
                (string) $collection->id
            );

            return $collection->fresh();
        });
    }

    /**
     * Correct an erroneously verified receipt (e.g. cash was never physically
     * received). VERIFIED -> REVERSED, with actor, timestamp and reason; the
     * row and its history are retained (never deleted) and the amount stops
     * counting as collected revenue. Idempotent for an already-reversed row.
     */
    public function reverse(string $id, int $reversedByUserId, ?string $reason = null): CommissionCollection
    {
        return DB::transaction(function () use ($id, $reversedByUserId, $reason): CommissionCollection {
            $collection = CommissionCollection::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($collection->status === CommissionCollection::STATUS_REVERSED) {
                return $collection;
            }

            if ($collection->status !== CommissionCollection::STATUS_VERIFIED) {
                throw new \InvalidArgumentException('Only verified commission collections can be reversed.');
            }

            $collection->update([
                'status' => CommissionCollection::STATUS_REVERSED,
                'reversed_by_user_id' => $reversedByUserId,
                'reversed_at' => now(),
                'reversal_reason' => $reason,
            ]);

            AuditLog::log(
                'COMMISSION_COLLECTION_REVERSED',
                'Verified commission cash receipt of PKR '.number_format((float) $collection->amount, 2).' reversed'.($reason ? ": {$reason}" : '.'),
                (string) $collection->tenant_id,
                'CommissionCollection',
                (string) $collection->id
            );

            return $collection->fresh();
        });
    }

    /** Actual platform commission cash verified received. */
    public function verifiedTotal(): float
    {
        return round((float) CommissionCollection::query()
            ->where('status', CommissionCollection::STATUS_VERIFIED)
            ->sum('amount'), 2);
    }

    public function pendingTotal(): float
    {
        return round((float) CommissionCollection::query()
            ->where('status', CommissionCollection::STATUS_PENDING)
            ->sum('amount'), 2);
    }

    private function normalizeReference(?string $reference): ?string
    {
        $reference = trim((string) $reference);

        return $reference === '' ? null : mb_substr($reference, 0, 100);
    }
}
