<div class="bg-[#F8F5EF] dark:bg-[#171513] text-[#171513] dark:text-[#F8F5EF] min-h-screen py-10">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
        <header class="space-y-2 border-b border-[#E7E5E4] dark:border-white/10 pb-6">
            <span class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#8F7239] dark:text-[#C6A15B]">My Shortlist</span>
            <h1 class="font-serif-luxury text-3xl sm:text-4xl text-[#171513] dark:text-white font-normal">Saved Vendors</h1>
            <p class="text-sm text-stone-600 dark:text-stone-300">Only you can see this list. Save vendors from the marketplace to compare them later.</p>
        </header>

        @if($favorites->isEmpty())
            <div class="border border-dashed border-[#C6A15B]/40 p-10 text-center space-y-3">
                <p class="font-serif-luxury text-xl">No saved vendors yet.</p>
                <a href="{{ route('public.vendors') }}" class="btn-gold !h-10 !px-5 text-xs font-bold inline-flex items-center">Browse the Marketplace</a>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                @foreach($favorites as $favorite)
                    @php($vendor = $favorite->tenant)
                    @if($vendor)
                        <article class="border border-[#E7E5E4] dark:border-white/10 bg-white dark:bg-[#1A1714] p-5 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <a href="{{ route('public.vendor-profile', $vendor->slug) }}" class="font-serif-luxury text-lg text-[#171513] dark:text-white hover:text-[#8F7239] dark:hover:text-[#C6A15B]">{{ $vendor->name }}</a>
                                @if($vendor->verified_at)
                                    <span class="text-[10px] font-bold uppercase text-[#8F7239] dark:text-[#C6A15B]">Verified</span>
                                @endif
                            </div>
                            @if($vendor->vendorCategory)
                                <p class="text-[11px] text-stone-500 dark:text-stone-400">{{ $vendor->vendorCategory->name }}</p>
                            @endif
                            @if($vendor->tagline)
                                <p class="text-xs text-stone-600 dark:text-stone-300 leading-relaxed">{{ \Illuminate\Support\Str::limit($vendor->tagline, 120) }}</p>
                            @endif
                            <div class="flex items-center justify-between pt-1 border-t border-[#E7E5E4] dark:border-white/10">
                                <a href="{{ route('public.vendor-quote', ['slug' => $vendor->slug]) }}" class="text-[11px] font-bold uppercase tracking-wider text-[#8F7239] dark:text-[#C6A15B] hover:underline">Request Quotation</a>
                                <button type="button" wire:click="remove('{{ $vendor->id }}')" class="text-[10px] font-bold uppercase tracking-wider text-red-600 hover:underline">Remove</button>
                            </div>
                        </article>
                    @endif
                @endforeach
            </div>
        @endif
    </div>
</div>
