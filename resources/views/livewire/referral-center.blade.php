<div class="max-w-5xl mx-auto px-4 py-10 space-y-8">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-[10px] font-mono uppercase tracking-widest text-[#8F7239]">Growth</p>
            <h1 class="font-serif-luxury text-3xl text-[#171513] dark:text-white">Referrals &amp; attribution</h1>
            <p class="text-sm text-stone-500 mt-2">Share your unique code or link. New registrations are tracked without exposing other customers' data.</p>
        </div>
        <a href="{{ route('help', ['search' => 'referral']) }}" class="btn-outline-gold !h-10 !px-4 text-xs">Referral guide</a>
    </div>

    @if($feedback)
        <div class="border border-[#C6A15B]/40 bg-[#C6A15B]/10 p-4 text-sm">{{ $feedback }}</div>
    @endif

    <section class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-6 space-y-5">
        <div class="grid grid-cols-1 md:grid-cols-[1fr_1fr_auto] gap-4 items-end">
            <div>
                <label class="block text-[10px] uppercase tracking-wider font-bold mb-2">Referral code</label>
                <input type="text" readonly value="{{ $referral->code }}" class="input-luxury w-full font-mono">
            </div>
            <div>
                <label class="block text-[10px] uppercase tracking-wider font-bold mb-2">Referral link</label>
                <input id="referral-link" type="text" readonly value="{{ $link }}" class="input-luxury w-full">
            </div>
            <button type="button" wire:click="share" class="btn-gold !h-11 !px-5 text-xs">Share link</button>
        </div>

        <div class="flex flex-wrap gap-3 text-xs">
            <span class="px-3 py-1 border border-stone-200 dark:border-white/10">Status: <strong>{{ $referral->status }}</strong></span>
            <span class="px-3 py-1 border border-stone-200 dark:border-white/10">Expires: <strong>{{ $referral->expires_at?->format('M d, Y') ?? 'No automatic expiry' }}</strong></span>
            <span class="px-3 py-1 border border-stone-200 dark:border-white/10">Shares: <strong>{{ $referral->share_count }}</strong></span>
        </div>

        @if(! $rewardsEnabled)
            <p class="text-xs text-stone-500 border-l-2 border-[#C6A15B] pl-3">
                Referral rewards are disabled. Attribution and reporting are active; monetary rewards, commissions, wallet credits and payouts require explicit owner-approved policy.
            </p>
        @endif
    </section>

    <section class="grid grid-cols-2 md:grid-cols-4 gap-4">
        @foreach(['total' => 'Total conversions', 'pending' => 'Pending', 'qualified' => 'Qualified', 'rejected' => 'Rejected'] as $key => $label)
            <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-5">
                <p class="text-[10px] uppercase tracking-wider text-stone-400">{{ $label }}</p>
                <p class="text-2xl text-[#171513] dark:text-white font-serif-luxury mt-2">{{ $stats[$key] }}</p>
            </div>
        @endforeach
    </section>

    <section class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-6">
        <h2 class="font-serif-luxury text-xl mb-4">Recent referrals</h2>
        @if(empty($stats['recent']))
            <p class="text-sm text-stone-500">No referral conversions yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-[10px] uppercase tracking-wider text-stone-400"><tr><th class="text-left py-2">Type</th><th class="text-left">Status</th><th class="text-left">Source</th><th class="text-left">Date</th></tr></thead>
                    <tbody class="divide-y divide-stone-200 dark:divide-white/10">
                        @foreach($stats['recent'] as $conversion)
                            <tr>
                                <td class="py-3">{{ str_replace('_', ' ', is_array($conversion) ? ($conversion['conversion_type'] ?? '') : $conversion->conversion_type) }}</td>
                                <td>{{ is_array($conversion) ? ($conversion['status'] ?? '') : $conversion->status }}</td>
                                <td>{{ is_array($conversion) ? ($conversion['source'] ?? '') : $conversion->source }}</td>
                                <td>{{ is_array($conversion) ? ($conversion['created_at'] ?? '') : $conversion->created_at?->format('M d, Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
