<div class="max-w-7xl mx-auto px-4 py-8 space-y-8">
    <div>
        <p class="text-[10px] font-mono uppercase tracking-widest text-[#C6A15B]">Platform administration</p>
        <h1 class="font-serif-luxury text-3xl">Referral &amp; lead attribution</h1>
        <p class="text-sm text-stone-500 mt-2">Real first-touch and last-touch records. No invented rewards or revenue. Rewards enabled: <strong>{{ $rewardsEnabled ? 'yes' : 'no' }}</strong>.</p>
    </div>

    <section class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <input wire:model.live.debounce.300ms="search" placeholder="Search referral / customer" class="input-luxury">
        <select wire:model.live="status" class="input-luxury">
            <option value="ALL">All conversion states</option>
            @foreach($statuses as $statusOption)<option value="{{ $statusOption }}">{{ $statusOption }}</option>@endforeach
        </select>
        <input wire:model.live.debounce.300ms="campaign" placeholder="Campaign / source / referral" class="input-luxury">
        <select wire:model.live="leadType" class="input-luxury">
            <option value="ALL">All lead types</option>
            @foreach($leadTypes as $type)<option value="{{ $type }}">{{ $type }}</option>@endforeach
        </select>
    </section>

    <section class="space-y-3">
        <h2 class="font-serif-luxury text-2xl">Referral conversions</h2>
        <div class="overflow-x-auto border border-stone-200 dark:border-white/10 bg-white dark:bg-[#171513]">
            <table class="w-full text-xs">
                <thead class="text-[10px] uppercase tracking-wider text-stone-400"><tr><th class="p-3 text-left">Referral</th><th class="p-3 text-left">Referred</th><th class="p-3 text-left">Type</th><th class="p-3 text-left">Source</th><th class="p-3 text-left">Status</th><th class="p-3 text-left">Date</th><th class="p-3 text-left">Actions</th></tr></thead>
                <tbody class="divide-y divide-stone-200 dark:divide-white/10">
                    @forelse($conversions as $conversion)
                        <tr>
                            <td class="p-3 font-mono">{{ $conversion->referral?->code }}<span class="block text-stone-500">{{ $conversion->referral?->owner?->name }}</span></td>
                            <td class="p-3">{{ $conversion->referredUser?->name }}<span class="block text-stone-500">{{ $conversion->referredUser?->email }}</span>{{ $conversion->referredTenant?->name }}</td>
                            <td class="p-3">{{ str_replace('_', ' ', $conversion->conversion_type) }}</td>
                            <td class="p-3">{{ $conversion->source }}</td>
                            <td class="p-3 font-bold">{{ $conversion->status }}</td>
                            <td class="p-3">{{ $conversion->created_at?->format('M d, Y H:i') }}</td>
                            <td class="p-3 space-x-2 whitespace-nowrap">
                                @if($conversion->status === 'PENDING')
                                    <button wire:click="markQualified('{{ $conversion->id }}')" class="text-emerald-600 hover:underline">Qualify</button>
                                    <button wire:click="rejectConversion('{{ $conversion->id }}')" class="text-red-600 hover:underline">Reject</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-8 text-center text-stone-500">No referral conversions match.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $conversions->links() }}
    </section>

    <section class="space-y-3">
        <h2 class="font-serif-luxury text-2xl">Campaign + source reporting</h2>
        <div class="overflow-x-auto border border-stone-200 dark:border-white/10 bg-white dark:bg-[#171513]">
            <table class="w-full text-xs">
                <thead class="text-[10px] uppercase tracking-wider text-stone-400"><tr><th class="p-3 text-left">Source</th><th class="p-3 text-left">Medium</th><th class="p-3 text-left">Campaign</th><th class="p-3 text-left">Referral</th><th class="p-3 text-left">Leads</th><th class="p-3 text-left">Converted</th></tr></thead>
                <tbody>
                    @forelse($campaignReport as $row)
                        <tr class="border-t border-stone-200 dark:border-white/10"><td class="p-3">{{ $row->utm_source ?: '—' }}</td><td class="p-3">{{ $row->utm_medium ?: '—' }}</td><td class="p-3">{{ $row->utm_campaign ?: '—' }}</td><td class="p-3">{{ $row->referral_code ?: '—' }}</td><td class="p-3">{{ $row->leads }}</td><td class="p-3">{{ $row->converted }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-stone-500">No campaign attribution yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="space-y-3">
        <h2 class="font-serif-luxury text-2xl">Lead inbox</h2>
        <div class="overflow-x-auto border border-stone-200 dark:border-white/10 bg-white dark:bg-[#171513]">
            <table class="w-full text-xs">
                <thead class="text-[10px] uppercase tracking-wider text-stone-400"><tr><th class="p-3 text-left">Lead type</th><th class="p-3 text-left">Tenant</th><th class="p-3 text-left">Source</th><th class="p-3 text-left">Referral</th><th class="p-3 text-left">Campaign</th><th class="p-3 text-left">Landing page</th><th class="p-3 text-left">Date</th></tr></thead>
                <tbody>
                    @forelse($leads as $lead)
                        <tr class="border-t border-stone-200 dark:border-white/10"><td class="p-3">{{ $lead->lead_type }}</td><td class="p-3">{{ $lead->tenant?->name }}</td><td class="p-3">{{ $lead->source ?: $lead->utm_source }}</td><td class="p-3">{{ $lead->referral_code }}</td><td class="p-3">{{ $lead->utm_campaign }}</td><td class="p-3 max-w-xs truncate" title="{{ $lead->landing_page }}">{{ $lead->landing_page }}</td><td class="p-3">{{ $lead->created_at?->format('M d, Y') }}</td></tr>
                    @empty
                        <tr><td colspan="7" class="p-8 text-center text-stone-500">No leads match.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $leads->links() }}
    </section>

    <section class="space-y-3">
        <h2 class="font-serif-luxury text-2xl">Referral ownership &amp; lifecycle</h2>
        <p class="text-sm text-stone-500">Revocation and reactivation are separate from conversion qualification. No code can be reassigned.</p>
        <div class="overflow-x-auto border border-stone-200 dark:border-white/10 bg-white dark:bg-[#171513]">
            <table class="w-full text-xs">
                <thead class="text-[10px] uppercase tracking-wider text-stone-400"><tr><th class="p-3 text-left">Code</th><th class="p-3 text-left">Owner</th><th class="p-3 text-left">Status</th><th class="p-3 text-left">Conversions</th><th class="p-3 text-left">Expiry</th><th class="p-3 text-left">Actions</th></tr></thead>
                <tbody>
                    @forelse($referrals as $referral)
                        <tr class="border-t border-stone-200 dark:border-white/10"><td class="p-3 font-mono">{{ $referral->code }}</td><td class="p-3">{{ $referral->owner?->name }}<span class="block text-stone-500">{{ $referral->owner?->email }}</span></td><td class="p-3">{{ $referral->status }}</td><td class="p-3">{{ $referral->conversions_count }}</td><td class="p-3">{{ $referral->expires_at?->format('M d, Y') ?? 'None' }}</td><td class="p-3 space-x-2">@if($referral->status === 'ACTIVE')<button wire:click="revokeReferral('{{ $referral->id }}')" class="text-red-600">Revoke</button>@elseif($referral->status === 'REVOKED')<button wire:click="reactivateReferral('{{ $referral->id }}')" class="text-emerald-600">Reactivate</button>@endif</td></tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-stone-500">No referrals yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
