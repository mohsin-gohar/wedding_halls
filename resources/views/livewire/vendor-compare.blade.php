<div class="bg-[#F8F5EF] dark:bg-[#171513] text-[#171513] dark:text-[#F8F5EF] min-h-screen py-10">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
        <header class="space-y-2 border-b border-[#E7E5E4] dark:border-white/10 pb-6">
            <span class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#8F7239] dark:text-[#C6A15B]">Side by Side</span>
            <h1 class="font-serif-luxury text-3xl sm:text-4xl text-[#171513] dark:text-white font-normal">Compare Vendors</h1>
            <p class="text-sm text-stone-600 dark:text-stone-300">Compare up to {{ \App\Livewire\VendorCompare::MAX }} publicly listed vendors side by side.</p>
            @if($vendors->isNotEmpty())
                <a href="{{ route('public.vendors', ['compare' => $vendors->pluck('id')->implode(',')]) }}"
                   class="inline-flex text-sm font-semibold text-[#8F7239] underline underline-offset-2 dark:text-[#C6A15B]">Change selected vendors</a>
            @endif
        </header>

        @if($vendors->isEmpty())
            <div class="border border-dashed border-[#C6A15B]/40 p-10 text-center space-y-3">
                <p class="font-serif-luxury text-xl">No vendors selected.</p>
                <p class="text-xs text-stone-500">Choose at least two marketplace cards to compare.</p>
                <a href="{{ route('public.vendors') }}" class="btn-gold !h-10 !px-5 text-xs font-bold inline-flex items-center">Browse the Marketplace</a>
            </div>
        @else
            <div class="overflow-x-auto border border-[#E7E5E4] dark:border-white/10">
                <table class="w-full text-left text-xs sm:text-sm">
                    <thead class="bg-[#171513] text-[#F8F5EF]">
                        <tr>
                            <th class="p-4 font-mono text-[10px] uppercase tracking-wider w-44">Criteria</th>
                            @foreach($vendors as $vendor)
                                <th class="p-4 align-top min-w-[220px]">
                                    <a href="{{ route('public.vendor-profile', $vendor->slug) }}" class="font-serif-luxury text-base normal-case hover:text-[#C6A15B]">{{ $vendor->name }}</a>
                                    @if($vendor->verified_at)
                                        <span class="block text-[9px] font-bold uppercase tracking-wider text-[#C6A15B] mt-1">Verified</span>
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E7E5E4] dark:divide-white/10">
                        <tr>
                            <td class="p-4 font-mono text-[10px] uppercase tracking-wider text-stone-500">Category</td>
                            @foreach($vendors as $vendor)
                                <td class="p-4">{{ $vendor->vendorCategory?->name ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td class="p-4 font-mono text-[10px] uppercase tracking-wider text-stone-500">City</td>
                            @foreach($vendors as $vendor)
                                <td class="p-4">{{ $vendor->city ?? '—' }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td class="p-4 font-mono text-[10px] uppercase tracking-wider text-stone-500">Rating</td>
                            @foreach($vendors as $vendor)
                                <td class="p-4">
                                    @if((int) $vendor->rating_count > 0)
                                        {{ number_format((float) $vendor->rating_avg, 1) }}★ <span class="text-stone-400">({{ $vendor->rating_count }})</span>
                                    @else
                                        <span class="text-stone-400">No reviews yet</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                        <tr>
                            <td class="p-4 font-mono text-[10px] uppercase tracking-wider text-stone-500">Active services</td>
                            @foreach($vendors as $vendor)
                                <td class="p-4">{{ $vendor->vendorServices->count() }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td class="p-4 font-mono text-[10px] uppercase tracking-wider text-stone-500">Service price range</td>
                            @foreach($vendors as $vendor)
                                @php
                                    $prices = $vendor->vendorServices->pluck('price_from')->filter(fn ($p) => (float) $p > 0);
                                @endphp
                                <td class="p-4 font-mono">
                                    @if($prices->isEmpty())
                                        <span class="text-stone-400">On request</span>
                                    @else
                                        PKR {{ number_format((float) $prices->min()) }} – {{ number_format((float) $prices->max()) }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                        <tr>
                            <td class="p-4 font-mono text-[10px] uppercase tracking-wider text-stone-500">Budget band</td>
                            @foreach($vendors as $vendor)
                                <td class="p-4 font-mono">
                                    @if($vendor->min_budget || $vendor->max_budget)
                                        {{ $vendor->min_budget ? number_format((float) $vendor->min_budget) : 'Any' }} – {{ $vendor->max_budget ? number_format((float) $vendor->max_budget) : 'Any' }}
                                    @else
                                        <span class="text-stone-400">Not specified</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                        <tr>
                            <td class="p-4 font-mono text-[10px] uppercase tracking-wider text-stone-500">Actions</td>
                            @foreach($vendors as $vendor)
                                <td class="p-4 space-y-2">
                                    <a href="{{ route('public.vendor-quote', ['slug' => $vendor->slug]) }}" class="block text-center py-2 border border-[#C6A15B]/50 hover:bg-[#C6A15B] hover:text-[#171513] text-[10px] font-bold uppercase tracking-wider transition">Request Quotation</a>
                                    <a href="{{ route('public.vendor-profile', $vendor->slug) }}" class="block text-center py-2 border border-[#E7E5E4] dark:border-white/15 text-[10px] font-bold uppercase tracking-wider hover:border-[#C6A15B] transition">View Profile</a>
                                </td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
