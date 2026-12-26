<?php

namespace App\Livewire\Concerns;

use App\Support\Turnstile;

trait VerifiesTurnstile
{
    public string $turnstileToken = '';

    protected function verifyTurnstile(string $action): bool
    {
        if (! Turnstile::enabled()) {
            return true;
        }

        $token = $this->turnstileToken;
        $this->turnstileToken = '';
        $this->dispatch('turnstile-reset');

        if (Turnstile::verify($token, $action)) {
            return true;
        }

        $this->addError('turnstileToken', Turnstile::MESSAGE);

        return false;
    }
}
