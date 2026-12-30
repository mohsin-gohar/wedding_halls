<?php

namespace App\Livewire;

use App\Models\Booking;
use App\Models\GuestRsvp;
use App\Support\PermissionMatrix;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class WhatsAppRsvpManager extends Component
{
    public ?string $selectedBookingId = null;

    // RSVP Add Modal
    public string $guest_name = '';

    public string $phone = '';

    // Read-only WhatsApp reply parser preview (no recipient required).
    public string $simMessage = 'Attending: 4';

    public ?string $simBotReply = null;

    private function authorizeRsvpAction(string $permission): void
    {
        $user = Auth::user();
        abort_unless($user && ! $user->isCustomer(), 403);
        abort_unless($user->isSuperAdmin() || $user->tenant_id, 403);
        abort_unless(PermissionMatrix::userCan($user, $permission), 403, 'Missing RSVP permission.');
    }

    public function mount()
    {
        $this->authorizeRsvpAction('rsvps.view');
        $user = Auth::user();
        if (! $user || (! $user->isSuperAdmin() && (! $user->tenant_id || $user->isCustomer()))) {
            abort(403, 'Unauthorized. Tenant staff access required.');
        }

        $query = Booking::whereIn('status', ['CONFIRMED', 'HOLD'])->latest();
        if (! $user->isSuperAdmin()) {
            $query->where('tenant_id', $user->tenant_id);
        }
        $firstBooking = $query->first();

        if ($firstBooking) {
            $this->selectedBookingId = $firstBooking->id;
        }
    }

    public function updatedSelectedBookingId($val)
    {
        $this->authorizeRsvpAction('rsvps.view');
        $this->simBotReply = null;
    }

    public function addGuest()
    {
        $this->authorizeRsvpAction('rsvps.manage');
        $this->validate([
            'guest_name' => 'required|string|min:3',
            'phone' => 'required|string|min:7',
            'selectedBookingId' => 'required|exists:bookings,id',
        ]);

        $user = Auth::user();
        if (! $user || (! $user->isSuperAdmin() && (! $user->tenant_id || $user->isCustomer()))) {
            abort(403, 'Unauthorized.');
        }

        $query = Booking::query();
        if (! $user->isSuperAdmin()) {
            $query->where('tenant_id', $user->tenant_id);
        }
        $booking = $query->findOrFail($this->selectedBookingId);

        GuestRsvp::create([
            'tenant_id' => $booking->tenant_id,
            'booking_id' => $booking->id,
            'guest_name' => $this->guest_name,
            'phone' => $this->phone,
            'attending_count' => 1,
            'rsvp_status' => 'TENTATIVE',
        ]);

        $this->guest_name = '';
        $this->phone = '';
    }

    public function simulateWhatsAppReply()
    {
        $this->authorizeRsvpAction('rsvps.manage');
        $this->validate(['simMessage' => 'required|string|max:1000']);

        // Match the webhook parser's supported replies, but never query a
        // guest invitation, mutate attendance, or send a message.
        $body = trim($this->simMessage);
        $suffix = ' Preview only. RSVP unchanged. No message sent.';

        if (preg_match('/(?:\bdecline\b|\bnahi\b|\bcannot\b|\bcancel\b|\bno\b)/i', $body)) {
            $this->simBotReply = 'Predicted RSVP: DECLINED (0 attendees).'.$suffix;

            return;
        }

        if (preg_match('/(?:\b(?:attending|yes|aunga|haan)\b(?:[\s:]*(\d+))?|\b(?:persons?|people|guests?|head)\b[\s:]*(\d+))/i', $body, $matches)
            || preg_match('/^(\d+)$/', $body, $matches)) {
            $guestCount = $matches[1] ?? $matches[2] ?? null;
            $count = $guestCount !== null && $guestCount !== ''
                ? max(1, min(20, (int) $guestCount))
                : 1;
            $this->simBotReply = "Predicted RSVP: ATTENDING ({$count} attendees).".$suffix;

            return;
        }

        $this->simBotReply = 'Reply is unclear. Please use YES, YES followed by a guest count, or NO.'.$suffix;
    }

    public function render()
    {
        $this->authorizeRsvpAction('rsvps.view');
        $user = Auth::user();
        $query = Booking::whereIn('status', ['CONFIRMED', 'HOLD'])->latest();
        if ($user && $user->tenant_id) {
            $query->where('tenant_id', $user->tenant_id);
        } else {
            $query->whereRaw('1 = 0');
        }
        $bookings = $query->take(15)->get();

        $rsvpsQuery = GuestRsvp::query();
        if ($user && $user->tenant_id && ! $user->isSuperAdmin()) {
            $rsvpsQuery->where('tenant_id', $user->tenant_id);
        } elseif (! $user || ! $user->isSuperAdmin()) {
            $rsvpsQuery->whereRaw('1 = 0');
        }

        $rsvps = $this->selectedBookingId
            ? (clone $rsvpsQuery)->where('booking_id', $this->selectedBookingId)->latest()->get()
            : collect([]);

        $attendingCount = $rsvps->where('rsvp_status', 'ATTENDING')->sum('attending_count');
        $declinedCount = $rsvps->where('rsvp_status', 'DECLINED')->count();
        $tentativeCount = $rsvps->where('rsvp_status', 'TENTATIVE')->count();

        return view('livewire.whats-app-rsvp-manager', [
            'bookings' => $bookings,
            'rsvps' => $rsvps,
            'attendingCount' => $attendingCount,
            'declinedCount' => $declinedCount,
            'tentativeCount' => $tentativeCount,
        ]);
    }
}
