<div class="max-w-6xl mx-auto px-4 sm:px-8 py-6 space-y-6 font-sans">
    <div class="pb-4 border-b border-[#E7E5E4] dark:border-white/10">
        <h1 class="font-serif-luxury text-2xl sm:text-3xl text-[#171513] dark:text-white font-normal">Availability Manager</h1>
        <p class="text-xs text-stone-500 dark:text-stone-400 mt-1">Control which weekdays you accept work and block specific dates. Customers filtering the marketplace by date only see vendors available that day.</p>
    </div>

    @if($feedbackMessage)
        <div class="p-3 border border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 text-xs">{{ $feedbackMessage }}</div>
    @endif
    @if($errorMessage)
        <div class="p-3 border border-red-500/40 bg-red-500/10 text-red-700 dark:text-red-300 text-xs">{{ $errorMessage }}</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
        <!-- Weekly rule -->
        <section class="border border-[#E7E5E4] dark:border-white/10 p-5 space-y-4">
            <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500">Weekly availability</h2>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                @foreach($days as $day => $label)
                    <label class="flex items-center gap-2 p-2.5 border border-[#E7E5E4] dark:border-white/10 cursor-pointer text-xs">
                        <input type="checkbox" wire:model="weekly.{{ $day }}" class="accent-[#C6A15B] w-4 h-4">
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
            <p class="text-[10px] text-stone-500">Unchecked = closed every week on that day. Date-specific blocks override below.</p>
            <button type="button" wire:click="saveWeekly" class="btn-gold !h-9 !px-5 text-xs font-bold font-mono">Save Weekly Availability</button>
        </section>

        <!-- Date blocks -->
        <section class="border border-[#E7E5E4] dark:border-white/10 p-5 space-y-4">
            <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500">Block a specific date</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Date *</label>
                    <input type="date" wire:model="blockDate" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                    @error('blockDate') <span class="block text-[10px] text-red-500 mt-1">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Note</label>
                    <input type="text" maxlength="200" wire:model="blockNote" placeholder="e.g. Already booked" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                </div>
            </div>
            <button type="button" wire:click="block" class="tbtn tbtn-red text-xs">Block Date</button>

            <div class="pt-3 border-t border-[#E7E5E4] dark:border-white/10">
                <h3 class="text-[10px] font-mono uppercase tracking-wider text-stone-500 mb-2">Currently blocked</h3>
                @forelse($blockedDates as $blocked)
                    <div class="flex items-center justify-between text-xs py-1.5 border-b border-dashed border-[#E7E5E4] dark:border-white/10">
                        <span>{{ $blocked->date?->format('d M Y') }} @if($blocked->note)<span class="text-stone-400">· {{ $blocked->note }}</span>@endif</span>
                        <button type="button" wire:click="unblock('{{ $blocked->date?->toDateString() }}')" class="text-[10px] font-bold uppercase text-[#8F7239] dark:text-[#C6A15B] hover:underline">Unblock</button>
                    </div>
                @empty
                    <p class="text-xs text-stone-400">No blocked dates.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
