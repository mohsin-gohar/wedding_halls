<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ServiceBookingException;
use App\Http\Controllers\Controller;
use App\Models\RFQ;
use App\Models\RFQBid;
use App\Services\RFQService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Authenticated RFQ API (canonical lifecycle).
 *
 * Authorization is server-side: the RFQ model policies plus the domain rules
 * in App\Services\RFQPolicy (invoked by RFQService). Customers own their RFQs
 * by `client_id`; vendors participate only when their tenant is addressed or
 * explicitly targeted. Every transition is transactional and row-locked.
 */
class RFQController extends Controller
{
    public function __construct(private RFQService $service) {}

    /** Create a quotation request. */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|min:3|max:150',
            'event_date' => 'nullable|date',
            'city' => 'nullable|string|max:80',
            'guest_count' => 'nullable|integer|min:1|max:100000',
            'budget_min' => 'nullable|numeric|min:0',
            'budget_max' => 'nullable|numeric|min:0|gte:budget_min',
            'requirements' => 'nullable|string|max:2000',
            'vendor_category_id' => 'required|integer|exists:vendor_categories,id',
            'tenant_id' => 'nullable|uuid|exists:tenants,id',
            'response_deadline_days' => 'nullable|integer|min:1|max:60',
        ]);

        $user = $request->user();

        if (! Gate::forUser($user)->allows('create', RFQ::class)) {
            return response()->json(['error' => 'Access denied'], 403);
        }

        try {
            $rfq = $this->service->createRFQ(
                $user,
                (int) $validated['vendor_category_id'],
                $validated['title'],
                array_merge($validated, ['tenant_id' => $validated['tenant_id'] ?? $user->tenant_id])
            );
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['error' => $exception->getMessage()], 422);
        }

        return response()->json([
            'rfq' => $rfq->fresh(['vendorCategory', 'client', 'targets']),
            'message' => 'RFQ created successfully',
        ], 201);
    }

    /** Show an RFQ with its bids (authorized principals only). */
    public function show(RFQ $rfq): JsonResponse
    {
        if (! Gate::allows('view', $rfq)) {
            return response()->json(['error' => 'Access denied'], 403);
        }

        return response()->json([
            'rfq' => $rfq->load(['vendorCategory', 'client', 'bids.vendor', 'targets']),
        ]);
    }

    /** Publish a draft RFQ. */
    public function publish(RFQ $rfq): JsonResponse
    {
        if (! Gate::allows('close', $rfq)) {
            return response()->json(['error' => 'Access denied'], 403);
        }

        if (! $this->service->publishRFQ($rfq)) {
            return response()->json(['error' => 'Cannot publish RFQ'], 409);
        }

        return response()->json(['rfq' => $rfq->fresh(), 'message' => 'RFQ published successfully']);
    }

    /** Invite vendor businesses to the RFQ. */
    public function inviteVendors(Request $request, RFQ $rfq): JsonResponse
    {
        if (! Gate::allows('close', $rfq)) {
            return response()->json(['error' => 'Access denied'], 403);
        }

        $validated = $request->validate([
            'vendor_ids' => 'required|array|min:1|max:50',
            'vendor_ids.*' => 'integer',
        ]);

        if (! $this->service->inviteVendors($rfq, $validated['vendor_ids'])) {
            return response()->json(['error' => 'This RFQ can no longer be targeted.'], 409);
        }

        return response()->json(['message' => 'Vendors invited successfully', 'targets' => $rfq->targets()->get()]);
    }

    /** Vendor submits a bid. */
    public function submitBid(Request $request, RFQ $rfq): JsonResponse
    {
        $validated = $request->validate([
            'bid_amount' => 'required|numeric|min:0.01|max:999999999.99',
            'proposal' => 'required|string|min:10|max:5000',
        ]);

        try {
            $bid = $this->service->submitBid($rfq, $request->user(), (float) $validated['bid_amount'], $validated['proposal']);
        } catch (ServiceBookingException $exception) {
            $status = (int) $exception->getCode();

            return response()->json(['error' => $exception->getMessage()], $status >= 400 && $status < 600 ? $status : 409);
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['error' => $exception->getMessage()], 422);
        }

        return response()->json(['bid' => $bid, 'message' => 'Bid submitted successfully'], 201);
    }

    /** Vendor revises its own pending bid. */
    public function reviseBid(Request $request, RFQBid $bid): JsonResponse
    {
        $validated = $request->validate([
            'bid_amount' => 'nullable|numeric|min:0.01|max:999999999.99',
            'proposal' => 'nullable|string|min:10|max:5000',
        ]);

        if (! $this->service->reviseBid($bid, $request->user(), $validated['bid_amount'] ?? null, $validated['proposal'] ?? null)) {
            return response()->json(['error' => 'This bid cannot be revised.'], 409);
        }

        return response()->json(['bid' => $bid->fresh(), 'message' => 'Bid revised successfully']);
    }

    /** Customer accepts a bid. */
    public function acceptBid(RFQBid $bid): JsonResponse
    {
        if (! $this->service->acceptBid($bid, request()->user())) {
            return response()->json(['error' => 'This bid cannot be accepted.'], 409);
        }

        return response()->json(['bid' => $bid->fresh(), 'message' => 'Bid accepted successfully']);
    }

    /** Customer rejects a bid. */
    public function rejectBid(RFQBid $bid): JsonResponse
    {
        if (! $this->service->rejectBid($bid, request()->user())) {
            return response()->json(['error' => 'This bid cannot be rejected.'], 409);
        }

        return response()->json(['bid' => $bid->fresh(), 'message' => 'Bid rejected successfully']);
    }

    /** Customer awards a bid (single award per RFQ). */
    public function awardBid(RFQBid $bid): JsonResponse
    {
        if (! $this->service->awardBid($bid, request()->user())) {
            return response()->json(['error' => 'This bid cannot be awarded.'], 409);
        }

        return response()->json(['bid' => $bid->fresh(), 'rfq' => $bid->rfq->fresh(), 'message' => 'Bid awarded successfully']);
    }

    /** Cancel an RFQ. */
    public function cancel(RFQ $rfq): JsonResponse
    {
        if (! $this->service->cancelRFQ($rfq, request()->user())) {
            return response()->json(['error' => 'Access denied or RFQ cannot be cancelled'], 403);
        }

        return response()->json(['rfq' => $rfq->fresh(), 'message' => 'RFQ cancelled successfully']);
    }
}
