<?php

namespace App\Livewire;

use App\Livewire\Concerns\VerifiesTurnstile;
use App\Models\ContactInquiry;
use App\Services\AttributionService;
use App\Services\ContactInquiryFollowup;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.public', ['title' => 'Contact Us — Riwaj Grand Pakistan'])]
class PublicContact extends Component
{
    use VerifiesTurnstile;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $city = 'Lahore';

    public string $eventDate = '';

    public string $message = '';

    public bool $isSubmitted = false;

    protected $rules = [
        'name' => 'required|string|min:3|max:100',
        'email' => 'required|email|max:150',
        'phone' => 'required|string|min:10|max:25',
        'city' => 'required|string|max:80',
        'eventDate' => 'nullable|date',
        'message' => 'required|string|min:10|max:2000',
    ];

    public function submitInquiry()
    {
        $throttleKey = 'contact-submit:'.request()->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $this->addError('message', 'Too many inquiries submitted. Please wait a minute and try again.');

            return;
        }

        // Count malformed submissions too, and consume the limit before writes.
        RateLimiter::hit($throttleKey, 60);

        $this->validate();

        if (! $this->verifyTurnstile('contact')) {
            return;
        }

        $inquiry = ContactInquiry::create([
            'name' => trim($this->name),
            'email' => trim($this->email),
            'phone' => trim($this->phone),
            'city' => trim($this->city),
            'event_date' => ! empty($this->eventDate) ? $this->eventDate : null,
            'message' => trim($this->message),
            'status' => 'NEW',
        ]);

        app(AttributionService::class)->recordLead('CONTACT_INQUIRY', (string) $inquiry->id, [
            'user_id' => auth()->id(),
            'converted_at' => now(),
        ]);

        // The inquiry survives task creation failure; the admin inbox is the
        // source of truth and can recover a missing task by inquiry ID.
        try {
            app(ContactInquiryFollowup::class)->ensureTask($inquiry);
        } catch (\Throwable $e) {
            Log::warning('Contact inquiry follow-up task could not be created.', [
                'inquiry_id' => $inquiry->id,
                'exception_type' => $e::class,
            ]);
        }

        $this->isSubmitted = true;
    }

    public function render()
    {
        return view('livewire.public-contact');
    }
}
