<div class="max-w-6xl mx-auto px-4 sm:px-8 py-8 space-y-6 font-sans">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[#E7E5E4] dark:border-white/10">
        <div>
            <h1 class="font-serif-luxury text-2xl sm:text-3xl text-[#171513] dark:text-white font-normal">{{ $billingEnabled ? 'Subscription & Billing' : 'Complimentary Access' }}</h1>
            <p class="text-xs text-stone-500 dark:text-stone-400 mt-1">
                @if($billingEnabled)
                    Review your plan, request a <strong>CASH</strong> renewal, or cancel at period end. Prices are shown in PKR.
                @else
                    Review your complimentary access window and preserved account history. Paid billing is disabled during free launch.
                @endif
            </p>
        </div>
        <a href="{{ route('help', ['search' => 'subscription']) }}" class="btn-outline-gold !h-9 !px-4 text-xs">Help</a>
        <span class="self-start px-3 py-1 text-[10px] font-mono font-bold uppercase tracking-wider rounded-full
            {{ $tenant->subscription_status === 'ACTIVE' ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' : ($tenant->subscription_status === 'TRIAL' ? 'bg-amber-500/15 text-amber-600' : 'bg-red-500/15 text-red-600') }}">
            {{ $tenant->subscription_status }}
        </span>
    </div>

    @if($feedbackMessage)
        <div class="p-3 border border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 text-xs">{{ $feedbackMessage }}</div>
    @endif
    @if($errorMessage)
        <div class="p-3 border border-red-500/40 bg-red-500/10 text-red-700 dark:text-red-300 text-xs">{{ $errorMessage }}</div>
    @endif

    <!-- Current plan -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="p-5 border border-[#E7E5E4] dark:border-white/10 bg-[#F8F5EF] dark:bg-white/5">
            <span class="block text-[10px] font-mono uppercase text-stone-500">Current plan</span>
            <span class="block font-cinzel text-lg font-bold text-[#171513] dark:text-white mt-1">{{ $tenant->subscriptionPlan?->name ?? $tenant->subscription_plan ?? 'Complimentary' }}</span>
        </div>
        <div class="p-5 border border-[#E7E5E4] dark:border-white/10 bg-[#F8F5EF] dark:bg-white/5">
            <span class="block text-[10px] font-mono uppercase text-stone-500">{{ $billingEnabled ? 'Billing cycle' : 'Access type' }}</span>
            <span class="block font-cinzel text-lg font-bold text-[#171513] dark:text-white mt-1">{{ $billingEnabled ? ($tenant->billing_cycle ?? 'MONTHLY') : 'Complimentary' }}</span>
        </div>
        <div class="p-5 border border-[#E7E5E4] dark:border-white/10 bg-[#F8F5EF] dark:bg-white/5">
            <span class="block text-[10px] font-mono uppercase text-stone-500">Expires</span>
            <span class="block font-cinzel text-lg font-bold text-[#171513] dark:text-white mt-1">{{ $tenant->subscription_expires_at?->format('d M Y') ?? 'No expiry recorded' }}</span>
            @if($daysRemaining !== null)
                <span class="block text-[10px] text-stone-500 mt-1">{{ $daysRemaining }} day(s) remaining</span>
            @endif
        </div>
        <div class="p-5 border border-[#E7E5E4] dark:border-white/10 bg-[#F8F5EF] dark:bg-white/5">
            <span class="block text-[10px] font-mono uppercase text-stone-500">{{ $billingEnabled ? 'Renewal status' : 'Access status' }}</span>
            @if($tenant->cancel_at_period_end)
                <span class="block font-cinzel text-lg font-bold text-red-600 mt-1">Cancels at period end</span>
                <button type="button" wire:click="resumeSubscription" class="mt-2 tbtn tbtn-green text-[10px]">Resume subscription</button>
            @else
                <span class="block font-cinzel text-lg font-bold text-emerald-600 mt-1">{{ $billingEnabled ? 'Active renewal' : 'No cancellation requested' }}</span>
                <button type="button" wire:click="requestCancellation"
                        wire:confirm="Cancel at the end of the current period? Access continues until expiry and your data is preserved."
                        class="mt-2 tbtn tbtn-red text-[10px]">Cancel at period end</button>
            @endif
        </div>
    </div>

    <!-- Renewal request -->
    <div class="border border-[#E7E5E4] dark:border-white/10 p-5 space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div>
                @if($billingEnabled)
                    <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500">Request a renewal (CASH)</h2>
                    <p class="text-[11px] text-stone-500 mt-1">A request stays <strong>PENDING</strong> until authorized platform finance staff verify the physical cash. No online payment is accepted and nothing is auto-charged.</p>
                @else
                    <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500">Complimentary access extension</h2>
                @endif
            </div>
        </div>

        @if(! $billingEnabled)
            <div class="p-3 border border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-300 text-xs">
                Paid renewal is disabled during free launch. If your access window has ended and you are eligible, contact the platform administrator to request a no-charge extension. Do not submit a payment.
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Plan *</label>
                    <select wire:model.live="selectedPlanId" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                        <option value="">Select plan…</option>
                        @foreach($plans as $plan)
                            <option value="{{ $plan->id }}">
                                {{ $plan->name }} — PKR {{ number_format((float) ($billingCycle === 'WEEKLY' ? $plan->price_weekly : ($billingCycle === 'YEARLY' ? $plan->price_yearly : $plan->price_monthly))) }}
                            </option>
                        @endforeach
                    </select>
                    @error('selectedPlanId') <span class="block text-[10px] text-red-500 mt-1">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Billing cycle *</label>
                    <select wire:model.live="billingCycle" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                        <option value="WEEKLY">Weekly</option>
                        <option value="MONTHLY">Monthly</option>
                        <option value="YEARLY">Yearly</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Cash receipt / voucher no.</label>
                    <input type="text" maxlength="100" wire:model="transactionReference" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                </div>
                <div>
                    <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Requested effective date</label>
                    <input type="date" wire:model="requestedEffectiveDate" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                    <p class="text-[10px] text-stone-500 mt-1">Recorded separately; actual change applies only after verified cash under approved policy.</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" wire:click="requestRenewal" class="btn-gold !h-9 !px-5 text-xs font-bold font-mono">Submit CASH Renewal Request</button>
                <button type="button" wire:click="requestUpgrade" class="btn-outline-gold !h-9 !px-5 text-xs">Request Upgrade</button>
                <button type="button" wire:click="requestDowngrade" class="btn-outline-gold !h-9 !px-5 text-xs">Request Downgrade</button>
                <span class="text-[10px] text-stone-500">The exact plan price for the selected cycle is enforced server-side.</span>
            </div>
        @endif
    </div>

    <!-- Payment history -->
    <div class="border border-[#E7E5E4] dark:border-white/10 p-5">
        <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500 mb-3">Subscription payment history</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead><tr class="text-left text-stone-500"><th class="py-2">Date</th><th class="py-2">Type / plan change</th><th class="py-2">Cycle</th><th class="py-2 text-right">Amount</th><th class="py-2">Method</th><th class="py-2">Status</th><th class="py-2">Effective</th></tr></thead>
                <tbody>
                    @forelse($payments as $payment)
                        <tr class="border-t border-[#E7E5E4] dark:border-white/10">
                            <td class="py-2 whitespace-nowrap">{{ $payment->created_at?->format('d M Y') }}</td>
                            <td class="py-2">{{ $payment->change_type ?: 'RENEWAL' }}<span class="block text-[10px] text-stone-500">{{ $payment->previousPlan?->name ?? '—' }} → {{ $payment->plan?->name ?? '—' }}</span><span class="block text-[10px] text-stone-400">{{ $payment->lifecycle_state }}</span></td>
                            <td class="py-2">{{ $payment->billing_cycle }}</td>
                            <td class="py-2 text-right font-mono">PKR {{ number_format((float) $payment->amount, 2) }}</td>
                            <td class="py-2">{{ $payment->payment_method }}</td>
                            <td class="py-2">
                                <span class="px-1.5 py-0.5 text-[10px] font-bold rounded
                                    {{ $payment->status === 'APPROVED' ? 'bg-emerald-500/15 text-emerald-600' : ($payment->status === 'PENDING' ? 'bg-amber-500/15 text-amber-600' : 'bg-red-500/15 text-red-600') }}">
                                    {{ $payment->status }}
                                </span>
                            </td>
                            <td class="py-2 whitespace-nowrap">{{ $payment->approved_effective_at?->format('d M Y') ?? $payment->requested_effective_at?->format('d M Y') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-6 text-center text-stone-400">No subscription payments recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Full subscription lifecycle history -->
    <div class="border border-[#E7E5E4] dark:border-white/10 p-5">
        <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500 mb-3">Plan, payment, renewal &amp; cancellation history</h2>
        @if($history->isEmpty())
            <p class="text-xs text-stone-400">No lifecycle history recorded yet.</p>
        @else
            <div class="space-y-2 max-h-96 overflow-y-auto">
                @foreach($history as $event)
                    <div class="border-t border-[#E7E5E4] dark:border-white/10 pt-2 text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2"><strong>{{ str_replace('_', ' ', $event->event) }}</strong><span class="text-stone-400">{{ $event->occurred_at?->format('d M Y H:i') }}</span></div>
                        <p class="text-stone-500 mt-1">{{ $event->from_plan_name ?? '—' }} → {{ $event->to_plan_name ?? '—' }} · {{ $event->from_billing_cycle ?? '—' }} → {{ $event->to_billing_cycle ?? '—' }} · {{ $event->from_status ?? '—' }} → {{ $event->to_status ?? '—' }}</p>
                        <p class="text-[10px] text-stone-400">Effective: {{ $event->effective_at?->format('d M Y H:i') ?? '—' }} · New expiry: {{ $event->new_expires_at?->format('d M Y H:i') ?? '—' }}</p>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
