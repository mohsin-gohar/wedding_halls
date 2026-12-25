<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Support\PortalLogin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.auth', ['title' => 'Reset Password — Riwaj Grand'])]
class ResetPassword extends Component
{
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    public bool $resetComplete = false;

    protected $rules = [
        'email' => 'required|email',
        'password' => 'required|string|min:8|confirmed',
        'token' => 'required|string',
    ];

    public function mount(?string $token = null, ?string $email = null): void
    {
        // Laravel's reset notification creates a query-string URL because
        // the named route has no path parameters. Livewire mount arguments
        // alone do not receive those query values.
        $token = $token ?? request()->query('token');
        $email = $email ?? request()->query('email');
        $this->token = is_string($token) ? $token : '';
        $this->email = is_string($email) ? $email : '';

        if (empty($this->token) || empty($this->email)) {
            $this->errorMessage = 'Invalid or expired password reset link. Please request a new one.';
        }
    }

    public function resetPassword(): void
    {
        $this->validate();

        $route = 'login';
        $authenticated = false;

        // Livewire update payloads carry component state, not top-level
        // request fields. Pass validated component state explicitly so the
        // reset cannot silently fail (or be driven by crafted query params).
        $status = Password::reset(
            [
                'email' => $this->email,
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
                'token' => $this->token,
            ],
            function (User $user, string $password) use (&$route, &$authenticated) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                if (PortalLogin::rejectionMessage($user) === null) {
                    Auth::login($user);
                    session()->regenerate();
                    session()->forget('2fa_verified');
                    $route = $user->portalHomeRoute();
                    $authenticated = true;
                } else {
                    Auth::logout();
                    session()->invalidate();
                    session()->regenerateToken();
                }
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            $this->resetComplete = true;
            $this->feedbackMessage = $authenticated
                ? 'Your password has been reset successfully. Continue to your portal.'
                : 'Your password has been reset successfully. Please sign in when your account is active.';

            $this->redirect(route($route), navigate: true);
        } else {
            $this->errorMessage = 'Invalid or expired password reset link. Please request a new one.';
        }
    }

    public function render()
    {
        return view('livewire.auth.reset-password');
    }
}
