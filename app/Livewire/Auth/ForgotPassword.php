<?php

namespace App\Livewire\Auth;

use App\Livewire\Concerns\VerifiesTurnstile;
use App\Support\MailDeliveryPath;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.auth', ['title' => 'Forgot Password — Riwaj Grand'])]
class ForgotPassword extends Component
{
    use VerifiesTurnstile;

    public string $email = '';

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public bool $resetLinkSent = false;

    protected $rules = [
        'email' => 'required|email',
    ];

    public function sendResetLink(): void
    {
        $this->validate();

        $throttleKey = 'password_reset|'.strtolower($this->email).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->errorMessage = "Too many reset requests. Please wait {$seconds} seconds and try again.";

            return;
        }

        RateLimiter::hit($throttleKey, 60);

        $this->errorMessage = null;
        $this->feedbackMessage = null;
        $this->resetLinkSent = false;

        if (! $this->verifyTurnstile('forgot_password')) {
            return;
        }

        $mailer = (string) (config('mail.driver') ?? config('mail.default'));
        // Permit only the isolated test array transport, never log or a
        // mixed delivery/log fallback. Do this before minting any token.
        $testArray = app()->environment('testing') && $mailer === 'array'
            && config('mail.mailers.array.transport') === 'array'
            && blank(config('mail.mailers.array.url'));
        if (! $testArray && ! MailDeliveryPath::isDeliveryOnly($mailer)) {
            $this->errorMessage = 'Password recovery email is temporarily unavailable. Please try again later or contact support.';

            return;
        }

        // Do not expose user existence, broker throttling, transport errors,
        // reset tokens or email bodies to the caller or application logs.
        try {
            Password::sendResetLink(['email' => $this->email]);
        } catch (Throwable) {
            Log::warning('Password recovery delivery attempt failed.');
        }

        $this->resetLinkSent = true;
        $this->feedbackMessage = 'If an account exists and email delivery is available, you will receive a password reset link. Please check your inbox.';
        $this->email = '';
    }

    public function render()
    {
        return view('livewire.auth.forgot-password');
    }
}
