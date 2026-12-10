<div class="bg-[#F8F5EF] dark:bg-[#171513] text-[#171513] dark:text-[#F8F5EF] min-h-screen py-10">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
        <header class="space-y-2 border-b border-[#E7E5E4] dark:border-white/10 pb-6">
            <span class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#8F7239] dark:text-[#C6A15B]">Multi-Vendor Quotation</span>
            <h1 class="font-serif-luxury text-3xl sm:text-4xl text-[#171513] dark:text-white font-normal">Request Quotes from Several Vendors</h1>
            <p class="text-sm text-stone-600 dark:text-stone-300">One request, many vendors. Each vendor sees only its own invitation and submits a private quotation; you compare them all in one place.</p>
        </header>

        @if($feedbackMessage)
            <div class="p-3 border border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 text-xs">{{ $feedbackMessage }}</div>
        @endif
        @if($errorMessage)
            <div class="p-3 border border-red-500/40 bg-red-500/10 text-red-700 dark:text-red-300 text-xs">{{ $errorMessage }}</div>
        @endif

        <form wire:submit="submit" class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">
            <!-- Vendor selection -->
            <section class="lg:col-span-2 space-y-4">
                <div class="border border-[#E7E5E4] dark:border-white/10 p-5 space-y-4">
                    <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500">1 · Choose vendors</h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Category *</label>
                            <select wire:model.live="categoryId" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                                <option value="">All categories</option>
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                            @error('categoryId') <span class="block text-[10px] text-red-500 mt-1">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">City</label>
                            <select wire:model.live="city" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                                <option value="All">All cities</option>
                                @foreach($cities as $availableCity)
                                    <option value="{{ $availableCity }}">{{ $availableCity }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @error('selectedVendorIds') <span class="block text-[10px] text-red-500">{{ $message }}</span> @enderror

                    <div class="max-h-[26rem] overflow-y-auto divide-y divide-[#E7E5E4] dark:divide-white/10 border border-[#E7E5E4] dark:border-white/10">
                        @forelse($vendors as $vendor)
                            <label class="flex items-center gap-3 p-3 cursor-pointer hover:bg-[#F8F5EF] dark:hover:bg-white/5">
                                <input type="checkbox" wire:model="selectedVendorIds" value="{{ $vendor->id }}" class="accent-[#C6A15B] w-4 h-4 shrink-0">
                                <span class="flex-1 min-w-0">
                                    <span class="block text-xs font-bold text-[#171513] dark:text-white truncate">{{ $vendor->name }}
                                        @if($vendor->verified_at) <span class="text-[9px] text-[#8F7239] dark:text-[#C6A15B] uppercase">verified</span> @endif
                                    </span>
                                    <span class="block text-[10px] text-stone-500 dark:text-stone-400">{{ $vendor->vendorCategory?->name }} · {{ $vendor->city }}
                                        @if($vendor->rating_avg > 0) · {{ number_format((float) $vendor->rating_avg, 1) }}★ @endif
                                    </span>
                                </span>
                            </label>
                        @empty
                            <p class="p-6 text-center text-xs text-stone-400">No marketplace vendors match these filters.</p>
                        @endforelse
                    </div>
                    <p class="text-[10px] text-stone-500">Selected: {{ count($selectedVendorIds) }} / 10</p>
                </div>

                <div class="border border-[#E7E5E4] dark:border-white/10 p-5 space-y-3">
                    <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500">2 · Event details</h2>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-3">
                            <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Request title *</label>
                            <input type="text" wire:model="title" maxlength="150" placeholder="e.g. Walima catering for 300 guests" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                            @error('title') <span class="block text-[10px] text-red-500 mt-1">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Event date</label>
                            <input type="date" wire:model="eventDate" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                        </div>
                        <div>
                            <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Guests</label>
                            <input type="number" min="1" wire:model="guestCount" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Budget min</label>
                                <input type="number" min="0" wire:model="budgetMin" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                            </div>
                            <div>
                                <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Budget max</label>
                                <input type="number" min="0" wire:model="budgetMax" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5">
                            </div>
                        </div>
                        <div class="sm:col-span-3">
                            <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Requirements</label>
                            <textarea wire:model="requirements" rows="3" maxlength="2000" placeholder="Menu, services, timings, special requests…" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2.5"></textarea>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Summary / submit -->
            <aside class="border border-[#C6A15B]/40 p-5 space-y-4 lg:sticky lg:top-24">
                <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500">3 · Review &amp; send</h2>
                <ul class="text-xs space-y-2 text-stone-600 dark:text-stone-300">
                    <li class="flex justify-between"><span>Vendors selected</span><strong class="text-[#171513] dark:text-white">{{ count($selectedVendorIds) }}</strong></li>
                    <li class="flex justify-between"><span>Category</span><strong class="text-[#171513] dark:text-white">{{ $categoryId !== '' ? ($categories->firstWhere('id', (int) $categoryId)?->name ?? '—') : 'All' }}</strong></li>
                    <li class="flex justify-between"><span>City</span><strong class="text-[#171513] dark:text-white">{{ $city }}</strong></li>
                    <li class="flex justify-between"><span>Payment</span><strong class="text-[#171513] dark:text-white">CASH only</strong></li>
                </ul>
                <p class="text-[10px] text-stone-500 leading-relaxed">Sending a request is free and is not a booking. Vendors respond with private quotations; you may accept or reject each one, and only one can be awarded.</p>
                <button type="submit" class="w-full btn-gold !h-11 text-xs font-bold uppercase tracking-wider">Send Request to Vendors</button>
                <a href="{{ route('customer.dashboard') }}" class="block text-center text-[11px] text-stone-500 hover:text-[#8F7239] dark:hover:text-[#C6A15B]">Back to My Quotes</a>
            </aside>
        </form>
    </div>
</div>
