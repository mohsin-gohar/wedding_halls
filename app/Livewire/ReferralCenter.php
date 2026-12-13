<?php

namespace App\Livewire;

use App\Services\ReferralService;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.public', ['title' => 'Referrals & Attribution — Riwaj Grand'])]
class ReferralCenter extends Component
{
    public string $feedback = '';

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function copyLink(): void
    {
        $this->share();
    }

    public function share(): void
    {
        $user = auth()->user();
        abort_unless($user, 403);

        app(ReferralService::class)->incrementShare($user);
        $this->feedback = 'Referral link ready. No reward is paid unless an owner-approved reward policy is enabled.';
    }

    public function render()
    {
        $user = auth()->user();
        abort_unless($user, 403);

        $referralService = app(ReferralService::class);
        $referral = $referralService->forUser($user);

        return view('livewire.referral-center', [
            'referral' => $referral,
            'link' => $referralService->referralLink($user),
            'stats' => $referralService->statsForUser($user),
            'rewardsEnabled' => (bool) config('referral.rewards_enabled', false),
        ]);
    }
}
