<div class="max-w-7xl mx-auto px-4 sm:px-8 py-6 space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-[#E7E5E4] dark:border-white/10">
        <div>
            <h1 class="font-serif-luxury text-2xl text-[#171513] dark:text-white font-normal">Commission Collections</h1>
            <p class="text-xs text-stone-500 dark:text-stone-400 mt-0.5">Record actual <strong>CASH</strong> commission receipts and verify them. Only verified rows count as collected revenue; pending or rejected claims never count.</p>
        </div>
        <a href="{{ route('admin.dashboard') }}?tab=revenue" class="tbtn tbtn-dark text-xs">Revenue Console</a>
    </div>

    @if(session('message'))
        <div class="p-3 border border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 text-xs">{{ session('message') }}</div>
    @endif

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="p-4 border border-[#E7E5E4] dark:border-white/10"><span class="block text-[10px] uppercase text-stone-500">Commission Earned</span><span class="font-cinzel text-xl font-bold text-[#171513] dark:text-white">PKR {{ number_format($summary['commissionEarned'], 2) }}</span></div>
        <div class="p-4 border border-[#E7E5E4] dark:border-white/10"><span class="block text-[10px] uppercase text-stone-500">Commission Collected</span><span class="font-cinzel text-xl font-bold text-[#171513] dark:text-white">PKR {{ number_format($summary['commissionCollected'], 2) }}</span></div>
        <div class="p-4 border border-[#E7E5E4] dark:border-white/10"><span class="block text-[10px] uppercase text-stone-500">Pending Verification</span><span class="font-cinzel text-xl font-bold text-[#171513] dark:text-white">PKR {{ number_format($summary['commissionPendingCollection'], 2) }}</span></div>
    </div>

    <!-- Record form -->
    <form wire:submit="record" class="border border-[#E7E5E4] dark:border-white/10 p-5 space-y-3">
        <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500">Record Cash Commission Receipt</h2>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Vendor / Tenant *</label>
                <select wire:model="tenantId" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                    <option value="">Select vendor…</option>
                    @foreach($tenants as $tenant)
                        <option value="{{ $tenant->id }}">{{ $tenant->name }}</option>
                    @endforeach
                </select>
                @error('tenantId') <span class="block text-[10px] text-red-500 mt-1">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Amount (PKR, CASH) *</label>
                <input type="number" step="0.01" min="0.01" wire:model="amount" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5 font-mono">
                @error('amount') <span class="block text-[10px] text-red-500 mt-1">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Transaction Reference</label>
                <input type="text" maxlength="100" wire:model="transactionReference" placeholder="Receipt / voucher number" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                @error('transactionReference') <span class="block text-[10px] text-red-500 mt-1">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Notes</label>
                <input type="text" maxlength="1000" wire:model="notes" placeholder="Which booking(s) this commission covers" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
            </div>
        </div>
        <button type="submit" class="btn-gold !h-9 !px-5 text-xs font-bold font-mono">Record CASH Receipt</button>
    </form>

    <!-- Ledger -->
    <div class="border border-[#E7E5E4] dark:border-white/10 p-5">
        <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500 mb-3">Recent Commission Collections</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead><tr class="text-left text-stone-500"><th class="py-2">Vendor</th><th class="py-2 text-right">Amount</th><th class="py-2">Method</th><th class="py-2">Reference</th><th class="py-2">Status</th><th class="py-2">Recorded</th><th class="py-2">Action</th></tr></thead>
                <tbody>
                    @forelse($collections as $collection)
                        <tr class="border-t border-[#E7E5E4] dark:border-white/10">
                            <td class="py-2">{{ $collection->tenant?->name ?? '—' }}</td>
                            <td class="py-2 text-right font-mono">PKR {{ number_format((float) $collection->amount, 2) }}</td>
                            <td class="py-2">{{ $collection->payment_method }}</td>
                            <td class="py-2">{{ $collection->transaction_reference ?? '—' }}</td>
                            <td class="py-2">
                                <span class="px-1.5 py-0.5 text-[10px] font-bold rounded
                                    {{ $collection->status === 'VERIFIED' ? 'bg-emerald-500/15 text-emerald-600' : ($collection->status === 'PENDING' ? 'bg-amber-500/15 text-amber-600' : 'bg-red-500/15 text-red-600') }}">
                                    {{ $collection->status }}
                                </span>
                            </td>
                            <td class="py-2 whitespace-nowrap">{{ $collection->created_at?->format('d M Y H:i') }}</td>
                            <td class="py-2">
                                @if($collection->status === 'PENDING')
                                    <button type="button" wire:click="verify('{{ $collection->id }}')" class="tbtn tbtn-green text-[10px]">Verify Cash</button>
                                    <button type="button" wire:click="reject('{{ $collection->id }}')" class="tbtn tbtn-red text-[10px]">Reject</button>
                                @elseif($collection->status === 'VERIFIED')
                                    <button type="button" wire:click="reverse('{{ $collection->id }}')"
                                            wire:confirm="Reverse this verified commission receipt? The record is retained and stops counting as collected revenue."
                                            class="tbtn tbtn-red text-[10px]">Reverse</button>
                                    <span class="block text-[10px] text-stone-400 mt-1">{{ $collection->verified_at?->format('d M Y H:i') }}</span>
                                @else
                                    <span class="text-stone-400">{{ $collection->reversed_at?->format('d M Y H:i') ?? $collection->rejected_at?->format('d M Y H:i') ?? '—' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-stone-400">No commission collections recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
