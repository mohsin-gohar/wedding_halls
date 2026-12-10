<div class="bg-[#F8F5EF] dark:bg-[#171513] text-[#171513] dark:text-[#F8F5EF] min-h-screen py-10">
    <script type="application/ld+json">{!! json_encode($breadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @foreach($localBusinessSchemas as $schema)
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @endforeach

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
        <!-- Breadcrumbs -->
        <nav aria-label="Breadcrumb" class="text-[11px] font-sans text-stone-500 dark:text-stone-400">
            <ol class="flex flex-wrap items-center gap-1.5">
                <li><a href="{{ url('/') }}" class="hover:text-[#C6A15B]">Home</a></li>
                <li aria-hidden="true">›</li>
                <li><a href="{{ route('public.vendors') }}" class="hover:text-[#C6A15B]">Vendors</a></li>
                <li aria-hidden="true">›</li>
                @if($citySlug ?? null)
                    <li><a href="{{ route('public.vendors.city', ['city' => $citySlug]) }}" class="hover:text-[#C6A15B]">{{ $cityName }}</a></li>
                    <li aria-hidden="true">›</li>
                @endif
                @if(($categorySlug ?? 'all') !== 'all')
                    <li><span class="text-[#8F7239] dark:text-[#C6A15B]">{{ $categoryName }}</span></li>
                @endif
            </ol>
        </nav>

        <!-- Hero -->
        <header class="space-y-3 max-w-3xl">
            <span class="text-[11px] font-bold uppercase tracking-[0.2em] text-[#8F7239] dark:text-[#C6A15B]">City Directory</span>
            <h1 class="font-serif-luxury text-3xl sm:text-5xl text-[#171513] dark:text-white font-normal">
                {{ $categorySlug === 'all'
                    ? $cityName.' Wedding & Event Vendors'
                    : $categoryName.' in '.$cityName }}
            </h1>
            <p class="text-sm text-stone-600 dark:text-stone-300 leading-relaxed">
                Discover verified {{ $categoryPhrase }} in {{ $cityName }}. Compare portfolios, packages, ratings and transparent PKR pricing; send a quotation request.
            </p>
            <div class="flex flex-wrap gap-2 pt-1">
                <a href="{{ route('public.vendors') }}?city={{ urlencode($cityName) }}" class="tbtn tbtn-dark text-xs">Filter directory</a>
                @if($categorySlug !== 'all')
                    <a href="{{ route('public.vendors.city', ['city' => $citySlug]) }}" class="tbtn tbtn-dark text-xs">All vendors in {{ $cityName }}</a>
                @endif
            </div>
        </header>

        <!-- Vendors -->
        @if($vendors->isEmpty())
            <div class="border border-dashed border-[#C6A15B]/40 p-10 text-center space-y-3">
                <p class="font-serif-luxury text-xl text-[#171513] dark:text-white">No listed vendors match right now.</p>
                <p class="text-xs text-stone-500 dark:text-stone-400">No verified, marketplace-visible vendors in this city{{ $categorySlug === 'all' ? '' : ' / category' }} yet. Nothing is fabricated to fill this page.</p>
                <a href="{{ route('public.vendors') }}" class="btn-gold !h-10 !px-5 text-xs font-bold inline-flex items-center">Browse all vendors</a>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                @foreach($vendors as $vendor)
                    <article class="border border-[#E7E5E4] dark:border-white/10 bg-white dark:bg-[#1A1714] p-5 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <a href="{{ route('public.vendor-profile', $vendor->slug) }}" class="font-serif-luxury text-lg text-[#171513] dark:text-white hover:text-[#8F7239] dark:hover:text-[#C6A15B]">
                                {{ $vendor->name }}
                            </a>
                            @if($vendor->verified_at)
                                <span class="text-[10px] font-bold uppercase text-[#8F7239] dark:text-[#C6A15B]" title="Verified">Verified</span>
                            @endif
                        </div>
                        @if($vendor->vendorCategory)
                            <p class="text-[11px] text-stone-500 dark:text-stone-400">{{ $vendor->vendorCategory->name }}</p>
                        @endif
                        @if($vendor->tagline)
                            <p class="text-xs text-stone-600 dark:text-stone-300 leading-relaxed">{{ \Illuminate\Support\Str::limit($vendor->tagline, 120) }}</p>
                        @endif
                        <div class="flex items-center justify-between text-[11px] text-stone-500 dark:text-stone-400 pt-1 border-t border-[#E7E5E4] dark:border-white/10">
                            <span>{{ $vendor->services_count }} services</span>
                            @if((int) $vendor->rating_count > 0)
                                <span>{{ round((float) $vendor->rating_avg, 1) }}★ ({{ $vendor->rating_count }})</span>
                            @endif
                        </div>
                        <a href="{{ route('public.vendor-quote', ['slug' => $vendor->slug]) }}" class="block w-full text-center py-2.5 border border-[#C6A15B]/50 hover:bg-[#C6A15B] hover:text-[#171513] text-xs font-bold uppercase tracking-wider transition">
                            Request Quotation
                        </a>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</div>
