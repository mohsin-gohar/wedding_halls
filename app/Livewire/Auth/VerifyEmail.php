<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Support\MailDeliveryPath;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.auth', ['title' => 'Verify Email — Riwaj Grand'])]
class VerifyEmail extends Component
{
    public string $email = '';

    public string $token = '';

    public bool $verified = false;

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public bool $resendAvailable = true;

    public function mount(?string $token = null, ?string $email = null): void
    {
        // The signed verification route carries token/email as query
        // parameters, not path parameters. Read them from the initial GET
        // request so visiting the email link actually verifies the account.
        $token = $token ?? request()->query('token');
        $email = $email ?? request()->query('email');

        if (is_string($token) && is_string($email) && $token !== '' && $email !== '') {
            $this->verifyEmail($token, $email);
        }
    }

    public function verifyEmail(?string $token = null, ?string $email = null): void
    {
        // Verification links are short-lived and signed. Checking the request
        // signature also prevents callers from invoking this Livewire action
        // with a copied deterministic token after the link has expired.
        if (! request()->hasValidSignature()) {
            $this->errorMessage = 'Invalid or expired verification link. Request a new one below.';

            return;
        }

        $token = $token ?? $this->token;
        $email = $email ?? $this->email;

        if (empty($token) || empty($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->errorMessage = 'Invalid or expired verification link. Request a new one below.';

            return;
        }

        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->errorMessage = 'Invalid or expired verification link. Request a new one below.';

            return;
        }

        $expectedToken = hash_hmac('sha256', $user->email.'|'.$user->id, config('app.key'));

        if (! hash_equals($expectedToken, $token)) {
            $this->errorMessage = 'Invalid or expired verification link. Request a new one below.';

            return;
        }

        if ($user->email_verified_at) {
            $this->verified = true;
            $this->feedbackMessage = 'Your email is already verified. You can now log in.';

            return;
        }

        // `email_verified_at` is deliberately not mass-assignable (a user must
        // never self-certify). This is a trusted server-side write after the
        // signed-link + token checks, so forceFill is required to persist it.
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->verified = true;
        $this->feedbackMessage = 'Your email has been verified successfully! You can now log in.';
    }

    public function resendVerification(): void
    {
        $email = strtolower(trim($this->email));
        $this->validate(['email' => ['required', 'email', 'max:255']]);

        $throttleKey = 'email_resend|'.$email.'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->errorMessage = "Too many requests. Please wait {$seconds} seconds.";

            return;
        }

        RateLimiter::hit($throttleKey, 60);

        $this->errorMessage = null;
        $this->feedbackMessage = null;

        // Never mint a verification link for a log or mixed fallback route.
        // This check is independent of whether the address exists.
        $mailer = (string) (config('mail.driver') ?? config('mail.default'));
        if (! MailDeliveryPath::isDeliveryOnly($mailer)) {
            $this->errorMessage = 'Verification email is temporarily unavailable. Please try again later or contact support.';

            return;
        }

        // Keep the response identical for unknown, already-verified and
        // pending accounts, including transport errors.
        $user = User::where('email', $email)->first();

        if ($user && ! $user->email_verified_at) {
            try {
                $token = hash_hmac('sha256', $user->email.'|'.$user->id, config('app.key'));
                $verificationUrl = URL::temporarySignedRoute(
                    'verify.email',
                    now()->addHour(),
                    ['token' => $token, 'email' => $user->email]
                );

                Mail::send('emails.verify-email', [
                    'user' => $user,
                    'token' => $token,
                    'verificationUrl' => $verificationUrl,
                ], function ($message) use ($user) {
                    $message->to($user->email)
                        ->subject('Verify Your Email Address — Riwaj Grand');
                });
            } catch (\Throwable) {
                Log::warning('Verification email delivery attempt failed.');
            }
        }

        $this->feedbackMessage = 'If this address is registered and still needs verification, and email delivery is available, a verification email will be sent.';
    }

    public function render()
    {
        return view('livewire.auth.verify-email');
    }
}
