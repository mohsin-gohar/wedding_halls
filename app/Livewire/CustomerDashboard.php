<?php

namespace App\Livewire;

use App\Exceptions\ServiceBookingException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\RFQ;
use App\Models\RFQBid;
use App\Models\ServiceBooking;
use App\Services\ServiceBookingService;
use App\Support\CashOnlyPayments;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use PDOException;
use RuntimeException;

#[Layout('components.layouts.public', ['title' => 'Customer Dashboard — Riwaj Grand Pakistan'])]
class CustomerDashboard extends Component
{
    public ?string $selectedBookingId = null;

    public ?Booking $viewingBooking = null;

    public string $cancellationReason = '';

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public string $activeTab = 'bookings';

    #[Locked]
    public ?string $cashReportBookingId = null;

    public string $cashReportAmount = '';

    public string $cashReportReference = '';

    public bool $cashReportAttested = false;

    public string $profileName = '';

    public string $profilePhone = '';

    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPassword_confirmation = '';

    public ?string $profileFeedback = null;

    public function mount()
    {
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('customer.login');
        }

        if (! $user->isCustomer()) {
            if ($user->isSuperAdmin()) {
                return redirect()->route('admin.dashboard');
            }

            return redirect()->route('dashboard');
        }

        $this->profileName = $user->name ?? '';
        $this->profilePhone = $user->phone ?? '';

        // Ownership is granted only through an explicit staff action that sets
        // bookings.customer_id. Matching an email string here would let anyone
        // register a known customer's address and take over their bookings.
    }

    public function switchTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['bookings', 'quotes', 'profile']) ? $tab : 'bookings';
        $this->profileFeedback = null;
        $this->errorMessage = null;
    }

    public function updateProfile(): void
    {
        $this->validate([
            'profileName' => 'required|string|min:3|max:100',
            'profilePhone' => 'required|string|min:10|max:25',
        ]);

        $user = Auth::user();
        $user->update([
            'name' => $this->profileName,
            'phone' => $this->profilePhone,
        ]);

        $this->profileFeedback = 'Profile details updated successfully!';
    }

    public function updatePassword(): void
    {
        $this->validate([
            'currentPassword' => 'required|string',
            'newPassword' => 'required|string|min:8|confirmed',
        ]);

        $user = Auth::user();

        if (! Hash::check($this->currentPassword, $user->password)) {
            $this->addError('currentPassword', 'The provided current password does not match.');

            return;
        }

        $user->update([
            'password' => Hash::make($this->newPassword),
        ]);

        $this->currentPassword = '';
        $this->newPassword = '';
        $this->newPassword_confirmation = '';
        $this->profileFeedback = 'Password changed successfully!';
    }

    public function viewBooking(string $bookingId)
    {
        $user = Auth::user();
        $this->viewingBooking = Booking::where('customer_id', $user->id)
            ->with(['hall.venue', 'package', 'payments', 'rsvps'])
            ->findOrFail($bookingId);

        $this->selectedBookingId = $bookingId;
    }

    public function closeBookingModal()
    {
        $this->viewingBooking = null;
        $this->selectedBookingId = null;
        $this->feedbackMessage = null;
    }

    public function requestCancellation(string $bookingId): void
    {
        $user = Auth::user();
        abort_unless($user, 403);
        $this->validate(['cancellationReason' => 'nullable|string|max:1000']);

        $reason = trim($this->cancellationReason) ?: 'Personal reasons';
        $receipt = DB::transaction(function () use ($bookingId, $user, $reason): AuditLog {
            $booking = Booking::where('customer_id', $user->id)
                ->lockForUpdate()
                ->findOrFail($bookingId);
            $receivedAt = now()->utc()->format('Y-m-d H:i:s').' UTC';

            // Preserve a durable, dated notice independent of mutable booking
            // notes. The concierge must still review it; no slot or money moves.
            $receipt = AuditLog::log(
                'CUSTOMER_BOOKING_CANCELLATION_REQUESTED',
                "Request received {$receivedAt} for booking {$booking->booking_reference}. Reason: {$reason}",
                $booking->tenant_id,
                'Booking',
                (string) $booking->id
            );

            $booking->update([
                'notes' => ($booking->notes ? $booking->notes."\n" : '')
                    ."Customer requested cancellation/reschedule [{$receivedAt}; receipt {$receipt->id}]: {$reason}",
            ]);

            return $receipt;
        });

        $this->feedbackMessage = 'Cancellation/reschedule request recorded (receipt '.$receipt->id.', '.$receipt->created_at->utc()->format('Y-m-d H:i:s').' UTC). This is not a cancellation, refund or reschedule confirmation.';
        $this->cancellationReason = '';
        if ($this->viewingBooking && (string) $this->viewingBooking->id === $bookingId) {
            $this->viewingBooking->refresh();
        }
    }

    /**
     * Customer accepts one of the quotations received on their own RFQ.
     *
     * Ownership is enforced here (not just in the service): the bid must
     * belong to an RFQ whose client_id is the signed-in customer, so a
     * tampered bid ID from someone else's RFQ can never be awarded.
     * The service itself re-checks OPEN/PENDING state under a row lock,
     * so a concurrent double-award is impossible.
     */
    public function acceptQuote(int $rfqBidId): void
    {
        $user = Auth::user();

        if (! $user) {
            abort(403, 'Unauthorized.');
        }

        $bid = RFQBid::query()->with('rfq')->find($rfqBidId);

        if (! $bid || ! $bid->rfq || (int) $bid->rfq->client_id !== (int) $user->id) {
            abort(404, 'Quotation not found.');
        }

        try {
            app(ServiceBookingService::class)
                ->acceptQuote($bid->id, $user->id);

            $this->feedbackMessage = 'Quotation accepted — your service booking has been created.';
        } catch (ServiceBookingException $e) {
            $this->feedbackMessage = null;
            $this->errorMessage = $e->getMessage();
        }
    }

    public function rejectQuote(int $rfqBidId): void
    {
        $user = Auth::user();

        if (! $user) {
            abort(403, 'Unauthorized.');
        }

        try {
            app(ServiceBookingService::class)
                ->rejectQuote($rfqBidId, $user->id);

            $this->feedbackMessage = 'Quotation rejected. Other vendors can still respond.';
        } catch (ServiceBookingException $e) {
            $this->feedbackMessage = null;
            $this->errorMessage = $e->getMessage();
        }
    }

    public function openCashReport(string $bookingId): void
    {
        $booking = $this->ownedServiceBooking($bookingId);
        $this->closeCashReport();
        $this->feedbackMessage = null;
        $this->errorMessage = null;

        if ($booking->status !== 'CONFIRMED') {
            $this->errorMessage = 'Cash can only be reported for a confirmed service booking.';

            return;
        }

        $this->cashReportBookingId = $booking->id;
    }

    public function closeCashReport(): void
    {
        $this->reset(['cashReportBookingId', 'cashReportAmount', 'cashReportReference', 'cashReportAttested']);
        $this->resetValidation(['cashReportAmount', 'cashReportReference', 'cashReportAttested']);
    }

    public function submitCashReport(): void
    {
        $booking = $this->ownedServiceBooking($this->cashReportBookingId ?? '');
        $this->feedbackMessage = null;
        $this->errorMessage = null;
        $this->cashReportReference = strtoupper(trim($this->cashReportReference));

        $data = $this->validate([
            'cashReportAmount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100000000'],
            'cashReportReference' => ['required', 'string', 'max:60', 'regex:~\A[A-Z0-9][A-Z0-9._/-]*\z~'],
            'cashReportAttested' => ['accepted'],
        ], [
            'cashReportReference.regex' => 'Use the receipt reference (letters, numbers, dots, hyphens, underscores or slashes).',
        ], [
            'cashReportAmount' => 'cash amount',
            'cashReportReference' => 'receipt reference',
            'cashReportAttested' => 'cash handover confirmation',
        ]);

        try {
            $result = app(ServiceBookingService::class)->submitCustomerPayment($booking, [
                'amount' => $data['cashReportAmount'],
                'method' => CashOnlyPayments::CASH,
                'reference' => $data['cashReportReference'],
            ], (int) Auth::id(), confirmedOnly: true);
        } catch (PDOException $e) {
            report($e);
            $this->errorMessage = 'The cash report could not be saved. Please try again.';

            return;
        } catch (ServiceBookingException|RuntimeException $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->closeCashReport();
        $this->feedbackMessage = ! empty($result['replayed'])
            ? 'This receipt reference has already been reported. No duplicate was added.'
            : 'Cash report submitted. Your balance has not changed; the vendor still needs to verify receipt.';
    }

    private function ownedServiceBooking(string $bookingId): ServiceBooking
    {
        $user = Auth::user();
        abort_unless($user?->isCustomer(), 403);

        return ServiceBooking::query()->forCustomer((int) $user->id)->findOrFail($bookingId);
    }

    public function render()
    {
        $user = Auth::user();
        if (! $user) {
            return view('livewire.customer-dashboard', [
                'bookings' => collect(),
                'rfqs' => collect(),
                'serviceBookings' => collect(),
                'totalSpent' => 0,
                'totalDue' => 0,
            ]);
        }

        $bookings = Booking::where('customer_id', $user->id)
            ->with(['hall.venue', 'package', 'payments'])
            ->latest()
            ->get();

        // Marketplace side: the customer's own RFQs (with vendor quote
        // responses) and any ServiceBookings created from awarded quotes.
        // Both are strictly scoped to the signed-in customer — there is no
        // request parameter that could widen either query.
        $rfqs = RFQ::where('client_id', $user->id)
            ->with(['vendorCategory', 'targets.tenant', 'bids.vendor.tenant'])
            ->latest()
            ->get();

        $serviceBookings = ServiceBooking::where('customer_id', $user->id)
            ->with(['tenant', 'vendorCategory'])
            ->withSum(['payments as pending_cash_amount' => fn ($payments) => $payments
                ->where('method', CashOnlyPayments::CASH)
                ->where('status', 'PENDING')
                ->where('kind', '!=', 'REFUND')], 'amount')
            ->latest()
            ->get();

        $totalSpent = $bookings->sum('advance_paid');
        $totalDue = $bookings->sum('balance_due');
        $totalGuests = $bookings->sum('guest_count');
        $upcomingBooking = $bookings->where('event_date', '>=', now()->toDateString())->sortBy('event_date')->first();

        return view('livewire.customer-dashboard', [
            'bookings' => $bookings,
            'rfqs' => $rfqs,
            'serviceBookings' => $serviceBookings,
            'totalSpent' => $totalSpent,
            'totalDue' => $totalDue,
            'totalGuests' => $totalGuests,
            'upcomingBooking' => $upcomingBooking,
        ]);
    }
}
