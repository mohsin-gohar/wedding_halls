<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Models\Hall;
use App\Models\HallView;
use App\Models\HallWishlist;
use App\Models\ListingInquiry;
use App\Models\Package;
use App\Models\PageVisit;
use App\Models\Review;
use App\Services\AttributionService;
use App\Services\Experimental\D1ListingInquiry;
use App\Services\HallAvailabilityService;
use App\Support\CalendarWindow;
use App\Support\Media;
use App\Support\ShiftWindows;
use Carbon\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('components.layouts.public')]
class PublicHallDetails extends Component
{
    #[Locked]
    public Hall $hall;

    #[Locked]
    public string $activePhoto = '';

    public bool $isWishlisted = false;

    public int $wishlistCount = 0;

    public int $totalViews = 0;

    public string $inquiryName = '';

    public string $inquiryPhone = '';

    public string $inquiryEmail = '';

    public string $inquiryMessage = '';

    public ?string $inquiryFeedback = null;

    #[Locked]
    public string $d1InquiryRequestKey = '';

    public function mount(?string $slug = null, ?string $id = null)
    {
        $identifier = $slug ?? $id;

        if (! $identifier) {
            abort(404, 'Venue not found.');
        }

        // 1. Strict Visibility: Support resolving by slug (preferred) or UUID fallback
        $isUuid = Str::isUuid($identifier);
        $this->hall = Hall::publicVisible()
            ->with(['venue', 'tenant'])
            ->where(function ($q) use ($identifier, $isUuid) {
                $q->where('halls.slug', $identifier);
                if ($isUuid) {
                    $q->orWhere('halls.id', $identifier);
                }
            })
            ->firstOrFail();

        if (config('d1_qa.listing_inquiry_enabled') === true && app()->environment('testing')) {
            $this->d1InquiryRequestKey = (string) Str::uuid();
        }

        $this->activePhoto = $this->displayImages()[0] ?? '';

        // Track page visit
        PageVisit::record(
            request()->path(),
            request()->route()->getName(),
            auth()->id() ? (string) auth()->id() : null,
            request()->ip(),
            request()->userAgent() ?? ''
        );

        // Track hall view
        $view = HallView::record(
            $this->hall->id,
            $this->hall->tenant_id,
            auth()->id() ? (string) auth()->id() : null,
            request()->ip(),
            request()->userAgent() ?? ''
        );

        // Compute analytics for this hall
        $this->totalViews = HallView::where('hall_id', $this->hall->id)->count();

        // Wishlist status
        $sessionId = session()->getId();
        $userId = auth()->id() ? (string) auth()->id() : null;
        $this->isWishlisted = HallWishlist::isWishlisted($this->hall->id, $userId, $sessionId);
        $this->wishlistCount = HallWishlist::countWishlists($this->hall->id);
        $now = now($this->calendarTimezone());
        $this->allowedYears = CalendarWindow::years($this->calendarTimezone());
        $this->calendarMonth = $now->format('Y-m');
        $this->selectedYear = CalendarWindow::clampYear((int) $now->format('Y'), $this->calendarTimezone());
        $this->selectedMonthNumber = CalendarWindow::clampMonth((int) $now->format('n'));

        $requestedDate = CalendarWindow::parseDate((string) request()->query('date', ''), $this->calendarTimezone());
        if ($requestedDate && CalendarWindow::contains($requestedDate, $this->calendarTimezone())) {
            $this->calendarMonth = $requestedDate->format('Y-m');
            $this->selectedYear = (int) $requestedDate->format('Y');
            $this->selectedMonthNumber = (int) $requestedDate->format('n');
            $this->selectedDate = $requestedDate->format('Y-m-d');
            $this->monthOffset = (int) Carbon::today($this->calendarTimezone())->startOfMonth()->diffInMonths($requestedDate->copy()->startOfMonth(), false);
        } else {
            $this->selectFirstBookableDateForCurrentMonth();
        }
    }

    public function submitInquiry(): void
    {
        $key = 'listing-inquiry:'.request()->ip().':'.$this->hall->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('inquiryMessage', 'Too many inquiries. Try again in a minute.');

            return;
        }

        // Count every submission attempt, including invalid payloads, and
        // consume the limit before persistence to close concurrent bursts.
        RateLimiter::hit($key, 60);

        $this->validate([
            'inquiryName' => 'required|string|min:2|max:120',
            'inquiryPhone' => 'required|string|min:7|max:30',
            'inquiryEmail' => 'nullable|email|max:160',
            'inquiryMessage' => 'required|string|min:10|max:1000',
        ]);

        // A guest may have kept this page open while the venue's eligibility
        // changed. Reapply the direct-link policy, not marketplace discovery.
        $hall = Hall::publicVisible()->whereKey($this->hall->getKey())->first();

        if (! $hall) {
            $this->inquiryFeedback = null;
            $this->addError('inquiryMessage', 'This venue is no longer available for inquiries.');

            return;
        }

        if (config('d1_qa.listing_inquiry_enabled') === true) {
            try {
                app(D1ListingInquiry::class)->save($hall, $this->d1InquiryRequestKey, $this->inquiryName,
                    $this->inquiryPhone, $this->inquiryEmail ?: null, $this->inquiryMessage);
                \App\Support\PlatformMetrics::flush();
            } catch (\Throwable) {
                $this->inquiryFeedback = null;
                $this->addError('inquiryMessage', 'Your inquiry could not be confirmed. Please retry the same details.');

                return;
            }

            $this->d1InquiryRequestKey = (string) Str::uuid();
            $this->reset('inquiryName', 'inquiryPhone', 'inquiryEmail', 'inquiryMessage');
            $this->inquiryFeedback = 'Your inquiry has been saved for venue staff to review. This is not a confirmed booking.';

            return;
        }

        $inquiry = ListingInquiry::create([
            'tenant_id' => $hall->tenant_id,
            'hall_id' => $hall->id,
            'name' => $this->inquiryName,
            'phone' => $this->inquiryPhone,
            'email' => $this->inquiryEmail ?: null,
            'purpose' => 'BOOKING',
            'message' => $this->inquiryMessage,
            'status' => 'NEW',
        ]);

        app(AttributionService::class)->recordLead('VENDOR_INQUIRY', (string) $inquiry->id, [
            'user_id' => auth()->id(),
            'tenant_id' => $hall->tenant_id,
            'converted_at' => now(),
        ]);

        AuditLog::log(
            'LISTING_INQUIRY',
            "Inquiry for [{$hall->name}] from {$this->inquiryName}.",
            $hall->tenant_id,
            'Hall',
            $hall->id
        );

        $this->reset('inquiryName', 'inquiryPhone', 'inquiryEmail', 'inquiryMessage');
        $this->inquiryFeedback = 'Your inquiry has been saved for venue staff to review. This is not a confirmed booking.';
    }

    public string $calendarMonth = '';

    public int $selectedYear = 0;

    public int $selectedMonthNumber = 1;

    public array $allowedYears = [];

    public int $monthOffset = 0; // 0 = current month, 1 = +1 month, 2 = +2 month

    public function jumpToYear(int $year): void
    {
        if (in_array($year, $this->allowedYears, true)) {
            $this->selectedYear = $year;
            $this->syncCalendarMonth();
        }
    }

    public function updatedSelectedYear(): void
    {
        $this->selectedYear = CalendarWindow::clampYear((int) $this->selectedYear, $this->calendarTimezone());
        $this->syncCalendarMonth();
    }

    public function updatedSelectedMonthNumber(): void
    {
        $this->selectedMonthNumber = CalendarWindow::clampMonth((int) $this->selectedMonthNumber);
        $this->syncCalendarMonth();
    }

    private function syncCalendarMonth(): void
    {
        $this->selectedYear = CalendarWindow::clampYear($this->selectedYear, $this->calendarTimezone());
        $this->selectedMonthNumber = CalendarWindow::clampMonth($this->selectedMonthNumber);

        $firstNavigable = CalendarWindow::firstNavigableMonth($this->calendarTimezone());
        if ($this->selectedYear === $firstNavigable->year) {
            $this->selectedMonthNumber = max($this->selectedMonthNumber, $firstNavigable->month);
        }

        $this->calendarMonth = sprintf('%04d-%02d', $this->selectedYear, $this->selectedMonthNumber);
        $today = Carbon::today($this->calendarTimezone())->startOfMonth();
        $target = Carbon::createFromFormat('!Y-m', $this->calendarMonth, $this->calendarTimezone())->startOfMonth();
        $this->monthOffset = (int) $today->diffInMonths($target, false);
        $this->selectFirstBookableDateForCurrentMonth();
    }

    public function prevMonth(): void
    {
        $this->previousMonth();
    }

    public function previousMonth(): void
    {
        $current = CalendarWindow::normalizeMonth($this->calendarMonth, $this->calendarTimezone());
        $prev = $current->copy()->subMonth();

        if ($prev->lt(CalendarWindow::firstNavigableMonth($this->calendarTimezone()))) {
            return;
        }

        $this->calendarMonth = $prev->format('Y-m');
        $this->selectedYear = (int) $prev->format('Y');
        $this->selectedMonthNumber = (int) $prev->format('n');
        $today = Carbon::today($this->calendarTimezone())->startOfMonth();
        $this->monthOffset = (int) $today->diffInMonths($prev, false);
        $this->selectFirstBookableDateForCurrentMonth();
    }

    public function nextMonth(): void
    {
        $current = CalendarWindow::normalizeMonth($this->calendarMonth, $this->calendarTimezone());
        $next = $current->copy()->addMonth();

        if ($next->year > CalendarWindow::endYear($this->calendarTimezone())) {
            return;
        }

        $this->calendarMonth = $next->format('Y-m');
        $this->selectedYear = (int) $next->format('Y');
        $this->selectedMonthNumber = (int) $next->format('n');
        $today = Carbon::today($this->calendarTimezone())->startOfMonth();
        $this->monthOffset = (int) $today->diffInMonths($next, false);
        $this->selectFirstBookableDateForCurrentMonth();
    }

    public function setMonth(int $offset): void
    {
        $today = Carbon::today($this->calendarTimezone())->startOfMonth();
        $maxOffset = ((CalendarWindow::endYear($this->calendarTimezone()) - $today->year) * 12) + (12 - $today->month);
        $this->monthOffset = max(0, min($maxOffset, $offset));
        $target = $today->copy()->addMonths($this->monthOffset);
        $this->calendarMonth = $target->format('Y-m');
        $this->selectedYear = (int) $target->format('Y');
        $this->selectedMonthNumber = (int) $target->format('n');
        $this->selectFirstBookableDateForCurrentMonth();
    }

    public function selectCalendarDate(string $date): void
    {
        $this->setSelectedDate($date);
    }

    public function triggerBooking(string $slotType, bool $isBooked): void
    {
        $selectedDate = CalendarWindow::parseDate($this->selectedDate, $this->calendarTimezone());

        if (! $selectedDate || ! CalendarWindow::contains($selectedDate, $this->calendarTimezone())) {
            $this->dispatch('luxury-alert',
                title: 'Select a Valid Date',
                message: 'Please choose an upcoming event date from the availability calendar before reserving a shift.',
                type: 'gold',
                confirmText: 'Choose Date',
            );

            return;
        }

        if (! in_array($slotType, ['AFTERNOON', 'EVENING', 'NIGHT'], true)) {
            return;
        }

        if ($isBooked) {
            $formattedDate = $selectedDate->format('l, M jS, Y');
            $this->dispatch('luxury-alert',
                title: 'Shift Already Booked',
                message: "The {$slotType} shift on {$formattedDate} for {$this->hall->name} has already been reserved and locked for an event. In strict compliance with our single-host protocol, double bookings are prohibited. Please choose another shift or date.",
                type: 'gold',
                confirmText: 'Acknowledge',
            );

            return;
        }

        $this->dispatch('openWalkInModal', [
            'hall_id' => $this->hall->id,
            'event_date' => $this->selectedDate,
            'slot_type' => $slotType,
        ]);
    }

    /** @return list<string> Listed media only; never substitute another venue. */
    public function displayImages(): array
    {
        $images = [$this->hall->cover_image, ...(is_array($this->hall->images) ? $this->hall->images : [])];

        return array_values(array_unique(array_filter($images, fn ($image) => is_string($image) && filled($image))));
    }

    public function setPhoto(string $url)
    {
        if (in_array($url, $this->displayImages(), true)) {
            $this->activePhoto = $url;
        }
    }

    public string $selectedDate = '';

    public function setSelectedDate(string $date): void
    {
        $selectedDate = CalendarWindow::parseDate($date, $this->calendarTimezone());

        if (! $selectedDate || ! CalendarWindow::contains($selectedDate, $this->calendarTimezone())) {
            return;
        }

        $targetMonth = CalendarWindow::normalizeMonth($this->calendarMonth, $this->calendarTimezone());

        if (! $selectedDate->isSameMonth($targetMonth)
            || ! $this->dateHasAvailableShift($selectedDate)) {
            return;
        }

        $this->selectedDate = $selectedDate->format('Y-m-d');
    }

    private function calendarTimezone(): string
    {
        return CalendarWindow::timezone($this->hall->tenant?->timezone);
    }

    private function selectFirstBookableDateForCurrentMonth(): void
    {
        $today = Carbon::today($this->calendarTimezone());
        $targetMonth = CalendarWindow::normalizeMonth($this->calendarMonth, $this->calendarTimezone());
        $startDate = $targetMonth->isSameMonth($today)
            ? $today
            : $targetMonth->copy()->startOfMonth();
        $endDate = $targetMonth->copy()->endOfMonth();

        $availability = app(HallAvailabilityService::class);
        $blockedByDate = $availability->monthBlockedSlots($this->hall, $startDate, $endDate);

        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            $blocked = $blockedByDate[$date->toDateString()] ?? [];

            if (count($blocked) < count(ShiftWindows::BOOKABLE_KEYS)) {
                $this->selectedDate = $date->format('Y-m-d');

                return;
            }
        }

        $this->selectedDate = $startDate->format('Y-m-d');
    }

    private function dateHasAvailableShift(Carbon $date): bool
    {
        return count(app(HallAvailabilityService::class)->blockedSlotsForHall($this->hall, $date))
            < count(ShiftWindows::BOOKABLE_KEYS);
    }

    public function toggleWishlist()
    {
        $sessionId = session()->getId();
        $userId = auth()->id() ? (string) auth()->id() : null;

        $isNowWishlisted = HallWishlist::toggle(
            $this->hall->id,
            $this->hall->tenant_id,
            $userId,
            $sessionId
        );

        $this->isWishlisted = $isNowWishlisted;
        $this->wishlistCount = HallWishlist::countWishlists($this->hall->id);

        $this->dispatch('wishlistUpdated', isWishlisted: $isNowWishlisted, count: $this->wishlistCount);
    }

    public function render()
    {
        $today = Carbon::today($this->calendarTimezone());

        $this->allowedYears = CalendarWindow::years($this->calendarTimezone());
        $targetDate = CalendarWindow::normalizeMonth($this->calendarMonth, $this->calendarTimezone());
        $this->calendarMonth = $targetDate->format('Y-m');
        $this->selectedYear = (int) $targetDate->format('Y');
        $this->selectedMonthNumber = (int) $targetDate->format('n');

        $selectedDate = CalendarWindow::parseDate($this->selectedDate, $this->calendarTimezone());
        if (! $selectedDate
            || ! CalendarWindow::contains($selectedDate, $this->calendarTimezone())
            || ! $selectedDate->isSameMonth($targetDate)) {
            $selectedDate = $targetDate->isSameMonth($today) ? $today : $targetDate->copy()->startOfMonth();
            $this->selectedDate = $selectedDate->format('Y-m-d');
        }

        $monthTitle = $targetDate->format('F Y');
        $monthName = strtoupper($targetDate->format('F'));
        $year = $targetDate->format('Y');

        $startOfMonth = $targetDate->copy()->startOfMonth();
        $endOfMonth = $targetDate->copy()->endOfMonth();
        $daysInMonth = $targetDate->daysInMonth;

        // 3 Upcoming Months List for quick selector tabs
        $upcomingMonths = [
            0 => ['label' => $today->format('M Y'), 'name' => $today->format('F')],
            1 => ['label' => $today->copy()->addMonths(1)->format('M Y'), 'name' => $today->copy()->addMonths(1)->format('F')],
            2 => ['label' => $today->copy()->addMonths(2)->format('M Y'), 'name' => $today->copy()->addMonths(2)->format('F')],
        ];

        // Generate calendar days for the entire target month
        $calendarDays = [];
        $cursor = $startOfMonth->copy();
        while ($cursor->lte($endOfMonth)) {
            $calendarDays[] = $cursor->copy();
            $cursor->addDay();
        }

        // Sunday-first weekday offset (0 = Sunday to 6 = Saturday)
        $startDayOfWeek = $startOfMonth->dayOfWeek;

        // Query bookings for this full month
        $startDate = $startOfMonth->format('Y-m-d');
        $endDate = $endOfMonth->format('Y-m-d');

        $availability = app(HallAvailabilityService::class);
        $storedWindows = $this->hall->tenant?->shift_windows;

        // Build monthGrid from the same conflict engine used by BookingService.
        // One booking query covers the whole month; the grid is folded in memory.
        $blockedByDate = $availability->monthBlockedSlots($this->hall, $startOfMonth, $endOfMonth);
        $monthGrid = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dayCarbon = $startOfMonth->copy()->day($d);
            $dateStr = $dayCarbon->format('Y-m-d');
            $dayAvailability = $availability->dayAvailability($this->hall, $dateStr, $blockedByDate[$dateStr] ?? []);

            $monthGrid[$d] = array_merge([
                'day' => $d,
                'date' => $dateStr,
                'dayOfWeek' => $dayCarbon->dayOfWeek,
                'dayName' => $dayCarbon->format('D'),
                'isPast' => $dayCarbon->isPast() && ! $dayCarbon->isToday(),
                'isToday' => $dayCarbon->isToday(),
            ], $dayAvailability);
        }

        // Details for currently selected date
        $selDateStr = $this->selectedDate ?: $startOfMonth->format('Y-m-d');
        $selCarbon = Carbon::parse($selDateStr);
        $selBlocked = $blockedByDate[$selDateStr] ?? $availability->blockedSlotsForHall($this->hall, $selDateStr);

        $selectedDayDetails = [
            'date' => $selDateStr,
            'formattedDate' => $selCarbon->format('l, M jS'),
            'afternoon' => [
                'name' => 'AFTERNOON',
                'time' => ShiftWindows::labelForSlot($storedWindows, 'AFTERNOON'),
                'icon' => '☀️',
                'isBooked' => isset($selBlocked['AFTERNOON']),
            ],
            'evening' => [
                'name' => 'EVENING',
                'time' => ShiftWindows::labelForSlot($storedWindows, 'EVENING'),
                'icon' => '🌄',
                'isBooked' => isset($selBlocked['EVENING']),
            ],
            'night' => [
                'name' => 'NIGHT',
                'time' => ShiftWindows::labelForSlot($storedWindows, 'NIGHT'),
                'icon' => '🌙',
                'isBooked' => isset($selBlocked['NIGHT']),
            ],
        ];

        // Ensure packages belong to this specific tenant or are platform standard offerings
        $packages = Package::where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('tenant_id')
                    ->orWhere('tenant_id', $this->hall->tenant_id);
            })
            ->get();

        $reviews = Review::approved()
            ->where('hall_id', $this->hall->id)
            ->with('booking:id,hall_id,customer_id,status')
            ->latest()
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (Review $review) => [
                'rating' => max(1, min(5, $review->rating)),
                'body' => $review->body,
                'verified' => $review->is_verified_booking
                    && $review->booking?->hall_id === $review->hall_id
                    && $review->booking?->customer_id === $review->user_id
                    && in_array($review->booking?->status, ['CONFIRMED', 'COMPLETED'], true),
            ]);

        return view('livewire.public-hall-details', [
            'reviews' => $reviews,
            'today' => $today,
            'targetDate' => $targetDate,
            'monthTitle' => $monthTitle,
            'monthName' => $monthName,
            'year' => $year,
            'upcomingMonths' => $upcomingMonths,
            'calendarDays' => $calendarDays,
            'startDayOfWeek' => $startDayOfWeek,
            'days' => $calendarDays, // alias for backwards compatibility
            'packages' => $packages,
            'images' => $this->displayImages(),
            'videos' => is_array($this->hall->videos) ? $this->hall->videos : [],
            'isWishlisted' => $this->isWishlisted,
            'wishlistCount' => $this->wishlistCount,
            'totalViews' => $this->totalViews,
            'monthGrid' => $monthGrid,
            'selectedDayDetails' => $selectedDayDetails,
            'allowedYears' => $this->allowedYears,
            'selectedYear' => $this->selectedYear,
            'selectedMonthNumber' => $this->selectedMonthNumber,
        ])->layout('components.layouts.public', [
            'title' => $this->hall->name.' — Riwaj Grand Pakistan',
            'metaDescription' => Str::limit(strip_tags($this->hall->publicDescription()), 155, '...'),
            'ogImage' => $this->activePhoto ? Media::publicUrl($this->activePhoto) : asset('images/riwaj-grand-mark.png'),
        ]);
    }
}
