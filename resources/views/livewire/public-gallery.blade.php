<div class="bg-[#F8F5EF] dark:bg-[#171513] text-[#171513] dark:text-[#F8F5EF] min-h-screen">

    <!-- ===================================================================
         SECTION 1: HERO & ARCHITECTURAL VISUALS HEADLINE
         =================================================================== -->
    <section class="parallax-window relative bg-[#171513] text-white py-20 border-b border-[#C6A15B]/30 overflow-hidden">
        <div class="parallax-bg opacity-30" data-parallax="0.25"
             style="background-image: url('{{ asset('images/riwaj-home-hero-1536.webp') }}');">
        </div>
        <div class="absolute inset-0 bg-gradient-to-t from-[#171513] via-[#171513]/75 to-[#171513]/90"></div>

        <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4 text-center">
            <div class="inline-flex items-center gap-2.5 px-4 py-1.5 rounded-full border border-[#C6A15B]/40 bg-[#171513]/90 text-[#D4AF67] text-[11px] font-medium tracking-[0.2em] uppercase font-sans">
                <span class="w-1.5 h-1.5 rounded-full bg-[#D4AF67]"></span>
                <span>Venue Photos &amp; Video Tours</span>
            </div>

            <h1 class="font-serif-luxury text-4xl sm:text-6xl text-white font-normal max-w-4xl mx-auto leading-tight" style="text-wrap: balance;">
                Photo &amp; Video Showcase
            </h1>

            <p class="text-sm sm:text-base text-stone-300 max-w-2xl mx-auto font-light leading-relaxed" style="text-wrap: pretty;">
                Browse photos and video tours shared by marketplace-listed venues. Media availability varies by venue.
            </p>
        </div>
    </section>


    <!-- ===================================================================
         SECTION 2: MINIMALIST FILTER TABS
         =================================================================== -->
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 -mt-6 relative z-20">
        <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/10 p-3 sm:p-4 rounded-2xl shadow-sm flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                @foreach(['ALL' => 'All Media', 'PHOTOS' => 'Venue Photos', 'VIDEOS' => 'Video Tours'] as $filter => $label)
                    <button type="button" wire:click="setCategory('{{ $filter }}')" aria-pressed="{{ $activeCategory === $filter ? 'true' : 'false' }}"
                            class="px-4 py-2 text-xs font-medium uppercase tracking-wider rounded-xl transition-colors {{ $activeCategory === $filter ? 'bg-[#171513] dark:bg-[#C6A15B] text-white dark:text-[#171513]' : 'bg-[#F8F5EF] dark:bg-white/5 text-stone-700 dark:text-stone-300' }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            <span class="text-xs font-sans text-stone-400">Media from marketplace-listed venues</span>
        </div>
    </section>


    <!-- ===================================================================
         SECTION 3: 4K VIDEO WALKTHROUGHS
         =================================================================== -->
    @if($activeCategory === 'ALL' || $activeCategory === 'VIDEOS')
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 space-y-8">
            <div class="flex items-center gap-2 border-b border-[#E7E5E4] dark:border-white/10 pb-3">
                <span class="w-2.5 h-2.5 bg-[#171513] rounded-full animate-pulse"></span>
                <h3 class="font-cinzel text-xl font-bold uppercase text-[#171513] dark:text-white">Venue Video Tours</h3>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                @forelse($halls->filter(fn ($hall) => filled($hall->videos[0] ?? null)) as $h)
                        <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/10 p-5 space-y-4 rounded-2xl shadow-sm hover:shadow-md transition">
                            <div class="aspect-video bg-black overflow-hidden rounded-xl border border-[#E7E5E4] dark:border-white/10">
                                <iframe title="Video tour of {{ $h->name }}" loading="lazy" src="{{ $h->videos[0] }}" class="w-full h-full" allowfullscreen></iframe>
                            </div>
                            <div class="flex items-center justify-between pt-1">
                                <div>
                                    <h4 class="font-serif-luxury text-xl font-medium text-[#171513] dark:text-white">{{ $h->name }}</h4>
                                    <span class="text-xs text-stone-500 dark:text-stone-400 font-sans">{{ $h->venue->city ?? 'Lahore' }} • Capacity: {{ $h->min_capacity }}-{{ $h->max_capacity }}</span>
                                </div>
                                <a href="{{ route('public.venue.details', $h->slug) }}" class="btn-obsidian dark:bg-white/10 dark:text-white dark:border-white/20 dark:hover:bg-[#C6A15B] dark:hover:text-[#171513] !h-8 !px-4 text-xs font-sans rounded-lg">
                                    Explore Hall &rarr;
                                </a>
                            </div>
                        </div>
                @empty
                    <p class="text-sm text-stone-500">No video tours have been published yet.</p>
                @endforelse
            </div>
        </section>
    @endif


    @if($activeCategory !== 'VIDEOS')
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 space-y-8" aria-labelledby="venue-photo-heading">
            <h2 id="venue-photo-heading" class="font-cinzel text-xl font-bold text-[#171513] dark:text-white">Venue Photo Highlights</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">
                @forelse($halls->filter(fn ($hall) => filled($hall->cover_image ?: ($hall->images[0] ?? null))) as $hall)
                    <a href="{{ route('public.venue.details', $hall->slug) }}" class="group rounded-xl border border-[#C6A15B]/30 overflow-hidden">
                        <div class="aspect-[4/3] overflow-hidden bg-stone-900">
                            <x-venue-listing-image :src="\App\Support\Media::publicUrl($hall->cover_image ?: $hall->images[0])" :hall-name="$hall->name" />
                        </div>
                        <p class="p-4 font-serif-luxury text-lg">{{ $hall->name }}</p>
                    </a>
                @empty
                    <p class="text-sm text-stone-500">No venue photos have been published yet.</p>
                @endforelse
            </div>
        </section>
    @endif

    <!-- ===================================================================
         SECTION 5: ATMOSPHERE & CELEBRATION MOMENTS
         =================================================================== -->
    <section class="py-16 bg-[#F8F5EF]/60 dark:bg-[#171513]/60 border-t border-b border-[#E7E5E4] dark:border-white/10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
            <div class="text-center space-y-2 max-w-2xl mx-auto">
                <span class="text-[10px] font-sans uppercase tracking-[0.2em] text-[#8F7239] dark:text-[#D4AF67] font-semibold block">
                    Signature Moments
                </span>
                <h2 class="font-serif-luxury text-3xl sm:text-4xl text-[#171513] dark:text-white font-normal" style="text-wrap: balance;">
                    Atmosphere &amp; Ambience
                </h2>
                <p class="text-xs text-stone-600 dark:text-stone-300 font-sans" style="text-wrap: pretty;">
                    Every function format brings its unique acoustic, floral, and culinary atmosphere.
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <div class="p-6 bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/10 rounded-2xl shadow-sm space-y-3">
                    <span class="text-xs font-sans font-semibold text-[#8F7239] dark:text-[#D4AF67] uppercase tracking-wider">Red Rose Opulence</span>
                    <h4 class="font-serif-luxury text-2xl text-[#171513] dark:text-white">Baraat Grandeur</h4>
                    <p class="text-xs text-stone-600 dark:text-stone-300 leading-relaxed font-sans">
                        Red velvet carpet walkways, royal crystal candelabras, and spotlighted bride-groom throned staging.
                    </p>
                </div>

                <div class="p-6 bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/10 rounded-2xl shadow-sm space-y-3">
                    <span class="text-xs font-sans font-semibold text-[#8F7239] dark:text-[#D4AF67] uppercase tracking-wider">Marigold &amp; Fairy Lights</span>
                    <h4 class="font-serif-luxury text-2xl text-[#171513] dark:text-white">Mehndi Festive Nights</h4>
                    <p class="text-xs text-stone-600 dark:text-stone-300 leading-relaxed font-sans">
                        Yellow and orange marigold flower drapes, cushioned low dholak seating, and energetic acoustic line-arrays.
                    </p>
                </div>

                <div class="p-6 bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/10 rounded-2xl shadow-sm space-y-3">
                    <span class="text-xs font-sans font-semibold text-[#8F7239] dark:text-[#D4AF67] uppercase tracking-wider">Silverware &amp; Pastels</span>
                    <h4 class="font-serif-luxury text-2xl text-[#171513] dark:text-white">Valima Elegance</h4>
                    <p class="text-xs text-stone-600 dark:text-stone-300 leading-relaxed font-sans">
                        Soft ivory and champagne pastels, silver cutlery dining arrangements, and live acoustic violin background music.
                    </p>
                </div>
            </div>
        </div>
    </section>


    <!-- ===================================================================
         SECTION 6: BOOK VENUE CTA
         =================================================================== -->
    <section class="py-16 bg-[#171513] text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col md:flex-row items-center justify-between gap-8">
            <div class="space-y-2">
                <span class="text-[10px] font-sans uppercase tracking-widest text-[#D4AF67] block font-semibold">
                    Inspired by Our Architecture?
                </span>
                <h3 class="font-serif-luxury text-2xl sm:text-3xl font-normal text-white" style="text-wrap: balance;">
                    Book an On-Site Private Venue Tour
                </h3>
                <p class="text-xs text-stone-300 font-light max-w-xl font-sans" style="text-wrap: pretty;">
                    Experience the majestic chandeliers, bridal suite staging, and heavy AC cooling in person before reserving your date.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-4 shrink-0">
                <button type="button" onclick="Livewire.dispatch('openWalkInModal')" class="btn-gold !h-11 !px-6 text-xs font-semibold uppercase tracking-wider font-sans rounded-xl transition-all active:scale-98">
                    Reserve Your Date
                </button>
                <a href="{{ route('public.venues') }}" class="btn-outline-gold !h-11 !px-6 text-xs font-semibold uppercase tracking-wider font-sans rounded-xl transition-all active:scale-98">
                    Browse All Venues &rarr;
                </a>
            </div>
        </div>
    </section>

</div>
