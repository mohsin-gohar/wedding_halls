<?php

namespace App\Livewire;

use App\Livewire\Concerns\VerifiesTurnstile;
use App\Models\User;
use App\Services\AttributionService;
use App\Services\ReferralService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

#[Layout('components.layouts.auth', ['title' => 'Create Account — Riwaj Grand'])]
class CustomerRegister extends Component
{
    use VerifiesTurnstile;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $referralCode = '';

    protected $rules = [
        'name' => 'required|string|min:3|max:100',
        'email' => 'required|email|unique:users,email',
        'phone' => 'required|string|min:10|max:25',
        'password' => 'required|string|min:8|confirmed',
        'referralCode' => 'nullable|string|max:32',
    ];

    public function mount(): void
    {
        $this->referralCode = mb_strtoupper(trim((string) request()->query('ref', request()->query('referral', ''))));
    }

    public function register()
    {
        $throttleKey = 'customer_register|'.request()->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->addError('name', "Aap dobara se register koshish nahi kar saktay. Baraye meherbani {$seconds} seconds intezar karein. (Too many registration attempts. Please wait {$seconds} seconds.)");

            return;
        }
        RateLimiter::hit($throttleKey, 60);

        $this->validate();

        if (! $this->verifyTurnstile('customer_register')) {
            return;
        }

        $sessionState = request()->hasSession()
            ? (array) request()->session()->get(AttributionService::SESSION_KEY, [])
            : [];
        $sessionReferral = (string) ($sessionState['referral_code'] ?? '');
        $referralCode = trim($this->referralCode ?: $sessionReferral);

        if ($referralCode !== '' && app(AttributionService::class)->normalizeReferralCode($referralCode) === null) {
            $this->addError('referralCode', 'The referral code is invalid.');

            return;
        }

        try {
            $user = DB::transaction(function () use ($referralCode): User {
                $user = User::create([
                    'name' => $this->name,
                    'email' => $this->email,
                    'phone' => $this->phone,
                    'role' => 'ROLE_CUSTOMER',
                    'password' => Hash::make($this->password),
                ]);

                $user->assignRole('ROLE_CUSTOMER');

                if ($referralCode !== '') {
                    app(ReferralService::class)->attributeRegistration($user, $referralCode, 'CUSTOMER_REGISTRATION');
                }

                app(AttributionService::class)->recordLead('CUSTOMER_REGISTRATION', (string) $user->id, [
                    'user_id' => $user->id,
                    'converted_at' => now(),
                ]);

                return $user;
            });
        } catch (RoleDoesNotExist) {
            Log::error('Customer registration unavailable: required role is missing.');
            $this->addError('email', 'Registration is temporarily unavailable. Please try again later.');

            return;
        } catch (\InvalidArgumentException $exception) {
            $this->addError('referralCode', $exception->getMessage());

            return;
        }

        Auth::login($user);
        session()->regenerate();
        session()->flash('message', 'Welcome to Riwaj Grand! Your customer account is ready.');

        return redirect()->route('customer.dashboard');
    }

    public function render()
    {
        return view('livewire.auth.customer-register');
    }
}
