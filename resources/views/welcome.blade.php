<x-layouts.public title="Riwaj Grand — Riwayat bhi, Jiddat bhi | Luxury Wedding Banquets & Marquees">

    <section aria-labelledby="riwaj-home-heading" class="relative isolate flex min-h-[min(650px,85svh)] items-center sm:min-h-[min(760px,85svh)] overflow-hidden border-b border-[#C6A15B]/30 bg-[#171513] text-[#F8F5EF]">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-20">
            <img
                src="{{ asset('images/riwaj-home-hero-1536.webp') }}"
                srcset="{{ asset('images/riwaj-home-hero-640.webp') }} 640w, {{ asset('images/riwaj-home-hero-1536.webp') }} 1536w"
                sizes="100vw" alt="" fetchpriority="high" decoding="async"
                class="!h-full w-full object-cover object-[58%_center] sm:object-center">
        </div>
        <div aria-hidden="true" class="absolute inset-0 -z-10 bg-gradient-to-t from-[#171513] via-[#171513]/75 to-[#171513]/35 sm:bg-gradient-to-r sm:from-[#171513] sm:via-[#171513]/80 sm:to-[#171513]/25"></div>

        <div class="mx-auto w-full max-w-7xl px-5 pb-20 pt-16 sm:px-8 sm:py-28 lg:px-12">
            <p class="mb-5 inline-flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.18em] text-[#F2DE9A] sm:mb-7">
                <span aria-hidden="true" class="h-px w-8 bg-[#C6A15B]"></span>
                Riwayat bhi, Jiddat bhi
            </p>
            <h1 id="riwaj-home-heading" class="max-w-3xl font-serif-luxury text-4xl font-normal leading-[1.04] tracking-tight sm:text-6xl lg:text-8xl">
                Find a setting<br class="hidden sm:block"> <span class="italic text-[#E8CC8E]">worthy of your wedding.</span>
            </h1>
            <p class="mt-5 max-w-xl text-sm leading-relaxed text-stone-200 sm:mt-7 sm:text-lg">
                Explore wedding halls, marquees and event vendors across Pakistan. Compare venues by date, city and guest count before planning a visit.
            </p>
            <div class="mt-7 flex flex-col gap-3 sm:mt-9 sm:flex-row">
                <a href="#search-section" class="btn-gold !min-h-12 !px-7 text-xs font-semibold uppercase tracking-wider">Find a venue</a>
                <a href="{{ route('public.vendors') }}" class="btn-outline-gold !min-h-12 !px-7 text-xs font-semibold uppercase tracking-wider">Browse event vendors</a>
            </div>
            @guest
                <a href="{{ route('register') }}" class="mt-5 inline-flex min-h-11 items-center text-sm text-[#F2DE9A] underline underline-offset-4 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#E8CC8E]">List your venue</a>
            @endguest
        </div>
    </section>

    <!-- ===================================================================
         2. FUNCTIONAL SEARCH BAR (Bespoke Concierge Search Console)
         =================================================================== -->
    <section class="relative -mt-10 z-20 max-w-6xl mx-auto scroll-mt-24 px-4 sm:px-6 lg:px-8" id="search-section" aria-labelledby="find-venue-heading">
        <div class="bg-white dark:bg-[#1C1917] border border-[#C6A15B]/30 rounded-2xl p-6 sm:p-8 shadow-[0_12px_36px_-8px_rgba(23,21,19,0.18)] dark:shadow-[0_20px_50px_rgba(0,0,0,0.7)]">
            <div class="text-center mb-6">
                <span class="text-[11px] uppercase tracking-[0.2em] text-[#8F7239] dark:text-[#C6A15B] font-semibold block mb-1.5 font-sans">Find Your Perfect Venue</span>
                <h2 id="find-venue-heading" class="font-serif-luxury text-2xl sm:text-3xl text-[#171513] dark:text-white font-normal">Search wedding venues</h2>
                <p class="text-xs sm:text-sm text-stone-600 dark:text-stone-400 mt-1">Browse all venues, or narrow your search by city, date and capacity.</p>
            </div>
            <form action="{{ route('public.venues') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
                <!-- City -->
                <div>
                    <label for="city" class="block text-[11px] font-semibold uppercase tracking-[0.06em] text-stone-700 dark:text-stone-300 mb-1.5 font-sans">City</label>
                    <select name="city" id="city" class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/15 text-sm focus:border-[#C6A15B] focus:ring-2 focus:ring-[#C6A15B]/25 rounded-lg">
                        <option value="All">All Cities</option>
                        <option value="Lahore">Lahore</option>
                        <option value="Karachi">Karachi</option>
                        <option value="Islamabad">Islamabad</option>
                        <option value="Rawalpindi">Rawalpindi</option>
                        <option value="Faisalabad">Faisalabad</option>
                        <option value="Multan">Multan</option>
                    </select>
                </div>

                <!-- Event Date -->
                <div>
                    <label for="date" class="block text-[11px] font-semibold uppercase tracking-[0.06em] text-stone-700 dark:text-stone-300 mb-1.5 font-sans">Event Date</label>
                    <input type="date" name="date" id="date" min="{{ now()->toDateString() }}" max="{{ \App\Support\CalendarWindow::lastMonth()->endOfMonth()->toDateString() }}" class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/15 text-sm focus:border-[#C6A15B] focus:ring-2 focus:ring-[#C6A15B]/25 rounded-lg">
                </div>

                <!-- Shift -->
                <div>
                    <label for="shift" class="block text-[11px] font-semibold uppercase tracking-[0.06em] text-stone-700 dark:text-stone-300 mb-1.5 font-sans">Shift</label>
                    <select name="shift" id="shift" class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/15 text-sm focus:border-[#C6A15B] focus:ring-2 focus:ring-[#C6A15B]/25 rounded-lg">
                        <option value="ALL">Any Shift</option>
                        <option value="EVENING">Evening Dinner ({{ \App\Support\ShiftWindows::labelForSlot(null, 'EVENING') }})</option>
                        <option value="AFTERNOON">Afternoon Lunch ({{ \App\Support\ShiftWindows::labelForSlot(null, 'AFTERNOON') }})</option>
                        <option value="NIGHT">Late Night Mehndi ({{ \App\Support\ShiftWindows::labelForSlot(null, 'NIGHT') }})</option>
                    </select>
                </div>

                <!-- Guest Count -->
                <div>
                    <label for="guests" class="block text-[11px] font-semibold uppercase tracking-[0.06em] text-stone-700 dark:text-stone-300 mb-1.5 font-sans">Guest Count</label>
                    <select name="guests" id="guests" class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/15 text-sm focus:border-[#C6A15B] focus:ring-2 focus:ring-[#C6A15B]/25 rounded-lg">
                        <option value="">Any guest count</option>
                        <option value="100">100+ Guests</option>
                        <option value="250">250+ Guests</option>
                        <option value="500">500+ Guests</option>
                        <option value="800">800+ Guests</option>
                        <option value="1200">1,200+ Guests</option>
                    </select>
                </div>

                <!-- Submit Button -->
                <div>
                    <button type="submit" class="btn-gold !w-full !h-[44px] text-xs font-semibold uppercase tracking-wider flex items-center justify-center gap-2">
                        <span>Search Halls</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </button>
                </div>
            </form>
        </div>
    </section>

    <!-- ===================================================================
         2b. OUR SERVICES — 4-column hospitality grid
         =================================================================== -->
    <section class="relative py-20 bg-[#171513] border-b border-[#C6A15B]/20 overflow-hidden">
        <div class="absolute inset-0 bg-palace-pattern opacity-50 pointer-events-none"></div>

        <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">
            <div class="text-center max-w-2xl mx-auto space-y-3 reveal-on-scroll">
                <span class="text-[11px] uppercase tracking-[0.2em] text-[#C6A15B] font-semibold block font-sans">
                    Curated Hospitality
                </span>
                <h2 class="font-serif-luxury text-3xl sm:text-5xl text-[#F8F5EF] font-normal">
                    Our Services
                </h2>
                <p class="text-sm text-stone-400 font-light leading-relaxed">
                    End-to-end luxury event solutions — from palatial ballrooms to authentic Mughlai catering and flawless on-day planning.
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                {{-- Grand Ballrooms --}}
                <div class="glass-card-lux rounded-2xl p-7 space-y-4 reveal-on-scroll reveal-delay-1 group">
                    <div class="w-11 h-11 rounded-xl border border-[#C6A15B]/35 flex items-center justify-center text-[#C6A15B] bg-[#C6A15B]/10 group-hover:bg-[#C6A15B] group-hover:text-[#171513] transition-colors duration-200">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6"/></svg>
                    </div>
                    <h3 class="font-serif-luxury text-xl text-[#F8F5EF] font-normal group-hover:text-[#E8DCBE] transition-colors">Grand Ballrooms</h3>
                    <p class="text-xs text-stone-400 leading-relaxed font-light">
                        Crystal-chandelier banquet halls with climate control, power backup, and bridal suites for up to 1,500 guests.
                    </p>
                    <a href="{{ route('public.venues') }}" class="text-[11px] font-semibold uppercase tracking-wider text-[#C6A15B] hover:text-[#E8DCBE] transition inline-flex items-center gap-1.5">
                        Explore Halls <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>

                {{-- Marquees & Lawns --}}
                <div class="glass-card-lux rounded-2xl p-7 space-y-4 reveal-on-scroll reveal-delay-2 group">
                    <div class="w-11 h-11 rounded-xl border border-[#C6A15B]/35 flex items-center justify-center text-[#C6A15B] bg-[#C6A15B]/10 group-hover:bg-[#C6A15B] group-hover:text-[#171513] transition-colors duration-200">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l9 6H3l9-6zM5 9v11m14-11v11M3 20h18M9 20v-5h6v5"/></svg>
                    </div>
                    <h3 class="font-serif-luxury text-xl text-[#F8F5EF] font-normal group-hover:text-[#E8DCBE] transition-colors">Marquees &amp; Lawns</h3>
                    <p class="text-xs text-stone-400 leading-relaxed font-light">
                        Expansive open-air marquees and manicured lawns, ideal for Mehndi pavilions and grand Barat receptions.
                    </p>
                    <a href="{{ route('public.venues') }}" class="text-[11px] font-semibold uppercase tracking-wider text-[#C6A15B] hover:text-[#E8DCBE] transition inline-flex items-center gap-1.5">
                        View Lawns <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>

                {{-- Catering Menus --}}
                <div class="glass-card-lux rounded-2xl p-7 space-y-4 reveal-on-scroll reveal-delay-3 group">
                    <div class="w-11 h-11 rounded-xl border border-[#C6A15B]/35 flex items-center justify-center text-[#C6A15B] bg-[#C6A15B]/10 group-hover:bg-[#C6A15B] group-hover:text-[#171513] transition-colors duration-200">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3v8a2 2 0 002 2v8M9 3v8m8-8c0 3-2 3-2 6v4h2v5M15 9c0 2 2 2 2 4"/></svg>
                    </div>
                    <h3 class="font-serif-luxury text-xl text-[#F8F5EF] font-normal group-hover:text-[#E8DCBE] transition-colors">Catering Menus</h3>
                    <p class="text-xs text-stone-400 leading-relaxed font-light">
                        Authentic Mughlai, BBQ, and continental feasts curated by master bawarchis with live counters and silver service.
                    </p>
                    <a href="{{ route('public.menus') }}" class="text-[11px] font-semibold uppercase tracking-wider text-[#C6A15B] hover:text-[#E8DCBE] transition inline-flex items-center gap-1.5">
                        View Menus <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>

                {{-- Event Planning --}}
                <div class="glass-card-lux rounded-2xl p-7 space-y-4 reveal-on-scroll reveal-delay-4 group">
                    <div class="w-11 h-11 rounded-xl border border-[#C6A15B]/35 flex items-center justify-center text-[#C6A15B] bg-[#C6A15B]/10 group-hover:bg-[#C6A15B] group-hover:text-[#171513] transition-colors duration-200">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                    </div>
                    <h3 class="font-serif-luxury text-xl text-[#F8F5EF] font-normal group-hover:text-[#E8DCBE] transition-colors">Event Planning</h3>
                    <p class="text-xs text-stone-400 leading-relaxed font-light">
                        Full-service décor, stage design, lighting, and dedicated coordinators to orchestrate your perfect celebration.
                    </p>
                    <a href="{{ route('public.services') }}" class="text-[11px] font-semibold uppercase tracking-wider text-[#C6A15B] hover:text-[#E8DCBE] transition inline-flex items-center gap-1.5">
                        Plan Event <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- ===================================================================
         3. FEATURED VENUES SHOWCASE — 3-column opulent image grid (Real DB)
         =================================================================== -->
    <section class="py-24 bg-[#171513] border-b border-[#C6A15B]/20" id="featured-venues">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">
            
            <div class="text-center max-w-2xl mx-auto space-y-3 reveal-on-scroll">
                <span class="text-[11px] uppercase tracking-[0.2em] text-[#C6A15B] font-semibold block font-sans">
                    Verified Luxury Inventory
                </span>
                <h2 class="font-serif-luxury text-3xl sm:text-5xl text-[#F8F5EF] font-normal">
                    Featured Venues
                </h2>
                <p class="text-sm text-stone-400 font-light leading-relaxed">
                    Each banquet operates its own live booking calendar and itemized quotation engine — zero double-bookings, guaranteed.
                </p>
            </div>

            <!-- Venues Grid -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                @forelse($halls as $hall)
                    @php
                        $coverImg = !empty($hall->cover_image) 
                            ? $hall->cover_image 
                            : ($hall->images[0] ?? 'https://images.unsplash.com/photo-1519167758481-83f550bb49b3?q=80&w=1000&auto=format&fit=crop');
                        $hasVideo = !empty($hall->videos) && count($hall->videos) > 0;
                    @endphp
                    <div class="group bg-[#1C1917] border border-[#C6A15B]/25 hover:border-[#C6A15B]/55 rounded-2xl transition-all duration-300 overflow-hidden hover:shadow-[0_12px_32px_-8px_rgba(0,0,0,0.6)] hover:-translate-y-0.5 flex flex-col justify-between">
                        <div>
                            <!-- Opulent 4:3 Image Banner with subtle frame -->
                            <div class="relative aspect-[4/3] overflow-hidden bg-stone-900">
                                <img loading="lazy" src="{{ $coverImg }}"
                                     alt="{{ $hall->name }}" 
                                     loading="lazy"
                                     decoding="async"
                                     class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700 opacity-90">
                                <div class="absolute inset-0 bg-gradient-to-t from-[#1C1917] via-transparent to-black/30"></div>

                                <!-- Location Badge -->
                                <span class="absolute top-4 left-4 px-3 py-1 rounded-full bg-black/75 text-stone-200 text-[11px] font-medium border border-white/15 backdrop-blur-md font-sans">
                                    {{ $hall->venue->city ?? 'Lahore' }} • {{ $hall->venue->area ?? 'Gulberg' }}
                                </span>

                                <!-- Capacity Badge -->
                                <span class="absolute bottom-4 left-4 px-3 py-1 rounded-full bg-black/75 text-stone-200 text-[11px] font-medium border border-white/15 backdrop-blur-md font-sans">
                                    {{ $hall->min_capacity }}–{{ $hall->max_capacity }} Guests
                                </span>

                                @if($hasVideo)
                                    <span class="absolute top-4 right-4 px-2.5 py-1 rounded-full bg-[#C6A15B] text-[#171513] text-[10px] font-bold uppercase tracking-wider flex items-center gap-1 shadow-md font-sans">
                                        <svg class="w-3 h-3 fill-current" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                        4K Tour
                                    </span>
                                @endif
                                
                                <!-- View Details Overlay -->
                                <div class="absolute inset-0 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity duration-300">
                                    <a href="{{ route('public.venue.details', $hall->slug) }}" wire:navigate.hover class="btn-gold !h-10 !px-6 text-xs font-semibold uppercase tracking-wider shadow-lg">
                                        View Details &rarr;
                                    </a>
                                </div>
                            </div>

                            <!-- Content Block -->
                            <div class="p-6 space-y-3">
                                <h3 class="font-serif-luxury text-2xl text-[#F8F5EF] font-medium leading-snug group-hover:text-[#E8DCBE] transition-colors duration-200">
                                    <a href="{{ route('public.venue.details', $hall->slug) }}" wire:navigate.hover>
                                        {{ $hall->name }}
                                    </a>
                                </h3>
                                <p class="text-xs text-stone-400 font-normal leading-relaxed line-clamp-2">
                                    {{ $hall->description ?? 'Spectacular 5-star wedding banquet ballroom with crystal chandeliers, climate control, and power backup.' }}
                                </p>
                                
                                <!-- Amenities Strip -->
                                <div class="pt-3 border-t border-white/10 flex flex-wrap gap-2 text-[11px] text-stone-300 font-medium font-sans">
                                    @if($hall->has_air_conditioning)
                                        <span class="px-2.5 py-0.5 rounded-md bg-white/5 border border-white/10">Central AC</span>
                                    @endif
                                    @if($hall->has_generator_backup)
                                        <span class="px-2.5 py-0.5 rounded-md bg-white/5 border border-white/10">100% Gen Backup</span>
                                    @endif
                                    @if($hall->has_bridal_room)
                                        <span class="px-2.5 py-0.5 rounded-md bg-white/5 border border-white/10">Bridal Lounge</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <!-- Card Action Footer -->
                        <div class="px-6 pb-6 pt-2 flex items-center justify-between border-t border-white/5">
                            <div>
                                <span class="text-[10px] uppercase font-semibold tracking-wider text-stone-400 block font-sans">Starting Shift Rate</span>
                                <strong class="font-cinzel text-lg text-[#C6A15B]">PKR {{ number_format($hall->base_rent) }}</strong>
                            </div>
                            <div class="flex items-center gap-2">
                                <a href="{{ route('public.venue.details', $hall->slug) }}" wire:navigate.hover class="btn-gold !h-9 !px-4 text-[11px] font-semibold uppercase tracking-wider rounded-lg">
                                    View Venue &rarr;
                                </a>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-span-3 text-center py-12 bg-[#171513] border border-white/10 rounded-xl">
                        <p class="text-stone-400 text-sm">No venues currently listed in this category.</p>
                    </div>
                @endforelse
            </div>

            @if($halls->count() > 0)
                <div class="text-center pt-2">
                    <a href="{{ route('public.venues') }}" class="btn-gold !h-11 !px-8 text-xs font-bold uppercase tracking-wider">
                        <span>View All Certified Venues &rarr;</span>
                    </a>
                </div>
            @endif

        </div>
    </section>

    <!-- ===================================================================
         3b. STATISTICS — Large gold numbers with ivory labels
         =================================================================== -->
    <section class="py-16 sm:py-20 bg-[#171513] border-b border-[#C6A15B]/20">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-8 sm:gap-10 text-center">
                <div class="space-y-1.5">
                    <span class="font-cinzel text-4xl sm:text-6xl font-bold text-[#C6A15B] block">100+</span>
                    <span class="text-xs sm:text-sm uppercase tracking-[0.16em] text-stone-300 font-medium font-sans">Verified Luxury Venues</span>
                </div>
                <div class="space-y-1.5 sm:border-x sm:border-white/10 sm:px-8">
                    <span class="font-cinzel text-4xl sm:text-6xl font-bold text-[#C6A15B] block">5,000+</span>
                    <span class="text-xs sm:text-sm uppercase tracking-[0.16em] text-stone-300 font-medium font-sans">Celebrations Hosted</span>
                </div>
                <div class="space-y-1.5">
                    <span class="font-cinzel text-4xl sm:text-6xl font-bold text-[#C6A15B] block">99.4%</span>
                    <span class="text-xs sm:text-sm uppercase tracking-[0.16em] text-stone-300 font-medium font-sans">Client Satisfaction</span>
                </div>
            </div>
        </div>
    </section>

    <!-- ===================================================================
         4. CINEMATIC PARALLAX BREAK 1: ROYAL HERITAGE & SCROLLING VISUAL
         =================================================================== -->
    <section class="relative py-28 sm:py-32 bg-fixed bg-cover bg-center overflow-hidden border-y border-[#C6A15B]/30"
             style="background-image: url('https://images.unsplash.com/photo-1511795409834-ef04bbd61622?q=80&w=2000&auto=format&fit=crop');">
        <!-- Deep Obsidian Translucent Filter -->
        <div class="absolute inset-0 bg-[#171513]/85 backdrop-blur-[1px]"></div>
        <div class="absolute inset-0 bg-gradient-to-r from-[#171513] via-transparent to-[#171513]"></div>

        <div class="relative z-10 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center space-y-6">
            <span class="text-[11px] uppercase tracking-[0.2em] text-[#C6A15B] font-semibold block font-sans">
                A Legacy of Majestic Hospitality
            </span>
            <h2 class="font-serif-luxury text-3xl sm:text-5xl md:text-6xl text-white font-normal leading-tight">
                "Where timeless traditions meet impeccable hospitality — every celebration crafted with grace."
            </h2>
            <p class="text-sm sm:text-base text-stone-300/90 max-w-2xl mx-auto font-light leading-relaxed">
                From candlelit Mehndi pavilions in Gulberg to palatial Barat ballrooms hosting 1,500 VIP guests along Islamabad Club Road.
            </p>
            <div class="pt-2 flex items-center justify-center gap-4">
                <a href="{{ route('public.venues') }}" class="btn-gold !h-11 !px-8 text-xs font-semibold uppercase tracking-wider">
                    <span>Explore All Wedding Halls &rarr;</span>
                </a>
            </div>
        </div>
    </section>

    <!-- ===================================================================
         5. POPULAR DESTINATIONS & CATEGORIES
         =================================================================== -->
    <section class="py-20 sm:py-24 bg-[#F8F5EF] dark:bg-[#171513] border-b border-[#E7E5E4] dark:border-white/10 transition-colors">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">
            
            <div class="text-center max-w-2xl mx-auto space-y-2">
                <span class="text-[11px] uppercase tracking-[0.2em] text-[#8F7239] dark:text-[#C6A15B] font-semibold block font-sans">
                    Curated Across Pakistan
                </span>
                <h2 class="font-serif-luxury text-3xl sm:text-4xl text-[#171513] dark:text-white font-normal">
                    Premier Wedding Destinations
                </h2>
                <p class="text-xs sm:text-sm text-stone-600 dark:text-stone-300 leading-relaxed font-normal">
                    From Gulberg and DHA Lahore to Clifton Karachi and the scenic foothills of Islamabad.
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                <!-- Lahore -->
                <a href="{{ route('public.venues', ['city' => 'Lahore']) }}" class="group relative aspect-[4/5] rounded-2xl overflow-hidden bg-stone-900 border border-stone-200/70 dark:border-white/10 shadow-sm hover:shadow-lg transition-all duration-300">
                    <img loading="lazy" src="https://images.unsplash.com/photo-1519741497674-611481863552?q=80&w=800&auto=format&fit=crop"
                         alt="Lahore Wedding Venues" 
                         class="w-full h-full object-cover group-hover:scale-103 transition-transform duration-700 opacity-75">
                    <div class="absolute inset-0 bg-gradient-to-t from-[#171513] via-black/20 to-transparent"></div>
                    <div class="absolute bottom-6 left-6 right-6 text-white space-y-1">
                        <span class="text-[10px] uppercase font-semibold tracking-[0.14em] text-[#C6A15B] font-sans">Punjab Heritage</span>
                        <h3 class="font-serif-luxury text-2xl font-normal">Lahore</h3>
                        <p class="text-xs text-stone-300 font-sans">Gulberg III • Cantt • DHA • Raiwind</p>
                    </div>
                </a>

                <!-- Islamabad -->
                <a href="{{ route('public.venues', ['city' => 'Islamabad']) }}" class="group relative aspect-[4/5] rounded-2xl overflow-hidden bg-stone-900 border border-stone-200/70 dark:border-white/10 shadow-sm hover:shadow-lg transition-all duration-300">
                    <img loading="lazy" src="https://images.unsplash.com/photo-1465495976277-4387d4b0b4c6?q=80&w=800&auto=format&fit=crop"
                         alt="Islamabad Wedding Venues" 
                         class="w-full h-full object-cover group-hover:scale-103 transition-transform duration-700 opacity-75">
                    <div class="absolute inset-0 bg-gradient-to-t from-[#171513] via-black/20 to-transparent"></div>
                    <div class="absolute bottom-6 left-6 right-6 text-white space-y-1">
                        <span class="text-[10px] uppercase font-semibold tracking-[0.14em] text-[#C6A15B] font-sans">Capital Elegance</span>
                        <h3 class="font-serif-luxury text-2xl font-normal">Islamabad</h3>
                        <p class="text-xs text-stone-300 font-sans">Club Road • E-11 • Chak Shahzad</p>
                    </div>
                </a>

                <!-- Karachi -->
                <a href="{{ route('public.venues', ['city' => 'Karachi']) }}" class="group relative aspect-[4/5] rounded-2xl overflow-hidden bg-stone-900 border border-stone-200/70 dark:border-white/10 shadow-sm hover:shadow-lg transition-all duration-300">
                    <img loading="lazy" src="https://images.unsplash.com/photo-1511795409834-ef04bbd61622?q=80&w=800&auto=format&fit=crop"
                         alt="Karachi Wedding Venues" 
                         class="w-full h-full object-cover group-hover:scale-103 transition-transform duration-700 opacity-75">
                    <div class="absolute inset-0 bg-gradient-to-t from-[#171513] via-black/20 to-transparent"></div>
                    <div class="absolute bottom-6 left-6 right-6 text-white space-y-1">
                        <span class="text-[10px] uppercase font-semibold tracking-[0.14em] text-[#C6A15B] font-sans">Coastal Splendor</span>
                        <h3 class="font-serif-luxury text-2xl font-normal">Karachi</h3>
                        <p class="text-xs text-stone-300 font-sans">Clifton • Karsaz • DHA Phase VIII</p>
                    </div>
                </a>

                <!-- Faisalabad / Multan -->
                <a href="{{ route('public.venues', ['city' => 'Faisalabad']) }}" class="group relative aspect-[4/5] rounded-2xl overflow-hidden bg-stone-900 border border-stone-200/70 dark:border-white/10 shadow-sm hover:shadow-lg transition-all duration-300">
                    <img loading="lazy" src="https://images.unsplash.com/photo-1464366400600-7168b8af9bc3?q=80&w=800&auto=format&fit=crop"
                         alt="Faisalabad Wedding Venues" 
                         class="w-full h-full object-cover group-hover:scale-103 transition-transform duration-700 opacity-75">
                    <div class="absolute inset-0 bg-gradient-to-t from-[#171513] via-black/20 to-transparent"></div>
                    <div class="absolute bottom-6 left-6 right-6 text-white space-y-1">
                        <span class="text-[10px] uppercase font-semibold tracking-[0.14em] text-[#C6A15B] font-sans">Grand Marquees</span>
                        <h3 class="font-serif-luxury text-2xl font-normal">Faisalabad</h3>
                        <p class="text-xs text-stone-300 font-sans">Canal Road • Jaranwala Road</p>
                    </div>
                </a>
            </div>

        </div>
    </section>

    <!-- ===================================================================
         6. WEDDING PACKAGES & AUTHENTIC PAKISTANI CATERING HIGHLIGHTS
         =================================================================== -->
    <section class="py-24 bg-[#F8F5EF] dark:bg-[#171513] transition-colors" id="packages">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-14">
            
            <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 border-b border-[#E7E5E4] dark:border-white/10 pb-6 reveal-on-scroll">
                <div class="space-y-2">
                    <span class="text-[11px] uppercase tracking-[0.2em] text-[#8F7239] dark:text-[#C6A15B] font-semibold block font-sans">
                        Five-Star Mughlai Culinary Arts
                    </span>
                    <h2 class="font-serif-luxury text-3xl sm:text-5xl text-[#171513] dark:text-white font-normal">
                        Wedding Feast Packages
                    </h2>
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('public.packages') }}" class="btn-gold !h-9 text-xs">
                        View Complete Menus &rarr;
                    </a>
                </div>
            </div>

            <!-- Packages Display -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                @forelse($packages as $pkg)
                    <div class="group bg-white dark:bg-[#1C1917] border border-[#E7E5E4] dark:border-white/15 hover:border-[#C6A15B]/60 dark:hover:border-[#C6A15B]/60 rounded-2xl transition-all duration-300 overflow-hidden reveal-on-scroll reveal-delay-{{ $loop->iteration }} shadow-xs hover:shadow-[0_12px_28px_-8px_rgba(23,21,19,0.08)] dark:hover:shadow-[0_16px_32px_-8px_rgba(0,0,0,0.6)] p-8 flex flex-col justify-between space-y-6">
                        <div class="space-y-4">
                            <div class="flex items-center justify-between border-b border-[#E7E5E4] dark:border-white/10 pb-4">
                                <span class="text-[11px] font-semibold uppercase tracking-[0.12em] text-[#8F7239] dark:text-[#C6A15B] font-sans">Pakistani Banquet</span>
                                <span class="text-xs font-medium text-stone-500 dark:text-stone-400 font-sans">Min {{ $pkg->min_guests }} Guests</span>
                            </div>
                            
                            <h3 class="font-serif-luxury text-2xl text-[#171513] dark:text-white font-medium group-hover:text-[#8F7239] dark:group-hover:text-[#E8DCBE] transition-colors">{{ $pkg->name }}</h3>
                            <p class="text-xs text-stone-600 dark:text-stone-300 font-normal leading-relaxed">
                                {{ $pkg->description }}
                            </p>

                            <!-- Menu Items -->
                            @if(is_array($pkg->menu_items_json))
                                <div class="pt-4 border-t border-[#E7E5E4] dark:border-white/10 space-y-2">
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach($pkg->menu_items_json as $item)
                                            <span class="px-2.5 py-1 rounded-md bg-[#F8F5EF] dark:bg-[#171513] text-[#171513] dark:text-stone-200 border border-[#E7E5E4] dark:border-white/10 text-[11px] font-sans">
                                                {{ is_array($item) ? implode(', ', $item) : $item }}
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="pt-6 border-t border-[#E7E5E4] dark:border-white/10 flex items-center justify-between">
                            <div>
                                <span class="text-[10px] uppercase font-semibold tracking-wider text-stone-500 dark:text-stone-400 block font-sans">Per Head Rate</span>
                                <strong class="font-cinzel text-xl text-[#171513] dark:text-[#C6A15B]">PKR {{ number_format($pkg->per_head_price) }}</strong>
                            </div>
                            <button onclick="Livewire.dispatch('openWalkInModal', { payload: { package_id: @js($pkg->id) } })" class="btn-obsidian !h-9 !px-4 text-xs font-semibold hover:border-[#C6A15B] hover:text-[#E8DCBE] transition-all flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                Reserve
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="col-span-3 text-center py-12 bg-white dark:bg-[#1C1917] rounded-2xl border border-[#E7E5E4] dark:border-white/10">
                        <p class="text-stone-500 text-sm">Packages will appear shortly.</p>
                    </div>
                @endforelse
            </div>

        </div>
    </section>

    <!-- ===================================================================
         7. INTERACTIVE WEDDING BUDGET & BAWARCHI ESTIMATOR (Client Feature)
         =================================================================== -->
    <section class="py-20 bg-[#171513] border-y border-[#C6A15B]/30 text-white" 
             x-data="{
                 guests: 350,
                 tier: 2200,
                 hallRent: 150000,
                 get cateringTotal() { return this.guests * this.tier; },
                 get grandTotal() { return this.cateringTotal + this.hallRent; },
                 get meatKg() { return Math.round(this.guests * 0.22); },
                 get riceKg() { return Math.round(this.guests * 0.16); },
                 get oilLiters() { return Math.round(this.guests * 0.05); }
             }">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">
            <div class="text-center max-w-3xl mx-auto space-y-3 reveal-on-scroll">
                <span class="text-[11px] font-semibold uppercase tracking-[0.2em] text-[#C6A15B] block font-sans">
                    Interactive Planning Assistant
                </span>
                <h2 class="font-serif-luxury text-3xl sm:text-5xl text-white font-normal">
                    Estimate Your Wedding Feast &amp; Hall Budget
                </h2>
                <p class="text-xs sm:text-sm text-stone-400 font-light">
                    Adjust your expected guest count and catering package to see estimated PKR costs and raw Bawarchi kitchen provisions.
                </p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center bg-[#1C1917] border border-white/10 rounded-2xl p-6 sm:p-10 reveal-on-scroll">
                <!-- Left: Interactive Controls (7 cols) -->
                <div class="lg:col-span-7 space-y-6">
                    <div>
                        <div class="flex justify-between items-center mb-2 text-xs">
                            <span class="text-stone-300 uppercase tracking-wider font-medium">Expected Guest Count:</span>
                            <span class="text-[#C6A15B] font-semibold text-base" x-text="guests + ' Guests'"></span>
                        </div>
                        <input type="range" min="100" max="1200" step="25" x-model.number="guests" 
                               class="w-full accent-[#C6A15B] cursor-pointer">
                        <div class="flex justify-between text-[11px] text-stone-400 mt-1">
                            <span>100 Guests</span>
                            <span>500 Guests</span>
                            <span>1,200+ Guests</span>
                        </div>
                    </div>

                    <!-- Package Tier Selection -->
                    <div>
                        <label class="block text-xs uppercase tracking-wider text-stone-300 font-medium mb-2.5">
                            Select Feast Menu Standard:
                        </label>
                        <div class="grid grid-cols-3 gap-3">
                            <button type="button" @click="tier = 1850; hallRent = 120000"
                                    :class="tier === 1850 ? 'border-[#C6A15B] bg-[#C6A15B]/15 text-[#E8DCBE] font-semibold' : 'border-white/10 text-stone-400 hover:border-white/25'"
                                    class="p-3.5 rounded-xl border text-center transition text-xs">
                                <div>Silver Feast</div>
                                <div class="text-[11px] opacity-75 mt-0.5">PKR 1,850/Head</div>
                            </button>

                            <button type="button" @click="tier = 2200; hallRent = 150000"
                                    :class="tier === 2200 ? 'border-[#C6A15B] bg-[#C6A15B]/15 text-[#E8DCBE] font-semibold' : 'border-white/10 text-stone-400 hover:border-white/25'"
                                    class="p-3.5 rounded-xl border text-center transition text-xs">
                                <div>Gold Mughlai</div>
                                <div class="text-[11px] opacity-75 mt-0.5">PKR 2,200/Head</div>
                            </button>

                            <button type="button" @click="tier = 2850; hallRent = 200000"
                                    :class="tier === 2850 ? 'border-[#C6A15B] bg-[#C6A15B]/15 text-[#E8DCBE] font-semibold' : 'border-white/10 text-stone-400 hover:border-white/25'"
                                    class="p-3.5 rounded-xl border text-center transition text-xs">
                                <div>Royal Imperial</div>
                                <div class="text-[11px] opacity-75 mt-0.5">PKR 2,850/Head</div>
                            </button>
                        </div>
                    </div>

                    <!-- Raw Kitchen Requirements Output -->
                    <div class="pt-4 border-t border-white/10 grid grid-cols-3 gap-4 text-center font-sans">
                        <div class="bg-[#171513] p-3.5 rounded-xl border border-white/10">
                            <span class="text-[10px] uppercase tracking-wider text-stone-400 block">Raw Meat</span>
                            <strong class="text-sm text-white mt-0.5 block" x-text="meatKg + ' kg'"></strong>
                        </div>
                        <div class="bg-[#171513] p-3.5 rounded-xl border border-white/10">
                            <span class="text-[10px] uppercase tracking-wider text-stone-400 block">Basmati Rice</span>
                            <strong class="text-sm text-white mt-0.5 block" x-text="riceKg + ' kg'"></strong>
                        </div>
                        <div class="bg-[#171513] p-3.5 rounded-xl border border-white/10">
                            <span class="text-[10px] uppercase tracking-wider text-stone-400 block">Pure Ghee / Oil</span>
                            <strong class="text-sm text-white mt-0.5 block" x-text="oilLiters + ' L'"></strong>
                        </div>
                    </div>
                </div>

                <!-- Right: Calculated Estimate Card (5 cols) -->
                <div class="lg:col-span-5 bg-[#171513] border border-[#C6A15B]/35 rounded-2xl p-6 sm:p-8 space-y-6">
                    <span class="text-[11px] font-semibold uppercase tracking-[0.16em] text-[#C6A15B] block font-sans">Indicative Banquet Estimate</span>
                    
                    <div class="space-y-3 text-xs border-b border-white/10 pb-4">
                        <div class="flex justify-between text-stone-300">
                            <span>Hall Shift Base Rent:</span>
                            <span class="text-white font-semibold" x-text="'PKR ' + Number(hallRent).toLocaleString()"></span>
                        </div>
                        <div class="flex justify-between text-stone-300">
                            <span x-text="'Catering (' + guests + ' × PKR ' + tier + '):'"></span>
                            <span class="text-white font-semibold" x-text="'PKR ' + Number(cateringTotal).toLocaleString()"></span>
                        </div>
                    </div>

                    <div>
                        <span class="text-[11px] uppercase tracking-wider text-stone-400 block font-sans">Estimated Grand Total</span>
                        <div class="font-serif-luxury text-3xl sm:text-4xl text-[#C6A15B] font-semibold mt-1"
                             x-text="'PKR ' + Number(grandTotal).toLocaleString()">
                        </div>
                        <span class="text-[11px] text-stone-400 block mt-1">Indicative estimate • Subject to applicable provincial sales taxes.</span>
                    </div>

                    <a :href="'{{ route('public.venues') }}?guests=' + guests" class="btn-gold !w-full !h-11 text-xs font-semibold uppercase tracking-wider block text-center">
                        View Matching Wedding Halls &rarr;
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- ===================================================================
         8. EDITORIAL GALLERY HIGHLIGHTS (Stages, Chandeliers & Floristry)
         =================================================================== -->
    <section class="py-20 sm:py-24 bg-[#171513] text-white border-t border-[#C6A15B]/30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">
            
            <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 border-b border-white/10 pb-6">
                <div class="space-y-2">
                    <span class="text-[11px] uppercase tracking-[0.2em] text-[#C6A15B] font-semibold block font-sans">
                        Visual Excellence
                    </span>
                    <h2 class="font-serif-luxury text-3xl sm:text-5xl text-white font-normal">
                        Bespoke Banqueting Aesthetics
                    </h2>
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('public.gallery') }}" class="btn-outline-gold !h-9 text-xs text-white">
                        <span>View Full Gallery &rarr;</span>
                    </a>
                </div>
            </div>

            <!-- Gallery Mosaic -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div class="relative aspect-[4/3] rounded-2xl overflow-hidden border border-white/10 group bg-stone-900 shadow-sm">
                    <img loading="lazy" src="https://images.unsplash.com/photo-1519167758481-83f550bb49b3?q=80&w=1000&auto=format&fit=crop"
                         alt="Crystal Chandeliers" 
                         class="w-full h-full object-cover group-hover:scale-103 transition-transform duration-700">
                    <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent"></div>
                    <div class="absolute bottom-4 left-4 text-white">
                        <span class="text-[10px] uppercase font-semibold tracking-wider text-[#C6A15B] font-sans">Lighting Architecture</span>
                        <h4 class="font-serif-luxury text-lg font-normal">Austrian Crystal Chandeliers</h4>
                    </div>
                </div>

                <div class="relative aspect-[4/3] rounded-2xl overflow-hidden border border-white/10 group bg-stone-900 shadow-sm">
                    <img loading="lazy" src="https://images.unsplash.com/photo-1511795409834-ef04bbd61622?q=80&w=1000&auto=format&fit=crop"
                         alt="Royal Stage Decor" 
                         class="w-full h-full object-cover group-hover:scale-103 transition-transform duration-700">
                    <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent"></div>
                    <div class="absolute bottom-4 left-4 text-white">
                        <span class="text-[10px] uppercase font-semibold tracking-wider text-[#C6A15B] font-sans">Stage Styling</span>
                        <h4 class="font-serif-luxury text-lg font-normal">Royal Floral Stage Thrones</h4>
                    </div>
                </div>

                <div class="relative aspect-[4/3] rounded-2xl overflow-hidden border border-white/10 group bg-stone-900 shadow-sm">
                    <img loading="lazy" src="https://images.unsplash.com/photo-1465495976277-4387d4b0b4c6?q=80&w=1000&auto=format&fit=crop"
                         alt="Imperial Dining Setup" 
                         class="w-full h-full object-cover group-hover:scale-103 transition-transform duration-700">
                    <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent"></div>
                    <div class="absolute bottom-4 left-4 text-white">
                        <span class="text-[10px] uppercase font-semibold tracking-wider text-[#C6A15B] font-sans">Imperial Banqueting</span>
                        <h4 class="font-serif-luxury text-lg font-normal">VIP Banquet Seating &amp; Silverware</h4>
                    </div>
                </div>
            </div>

        </div>
    </section>

    <!-- ===================================================================
         9. CINEMATIC PARTNER SECTION FOR VENUE OWNERS (Rent Admin)
         =================================================================== -->
    <section class="relative py-24 sm:py-28 bg-fixed bg-cover bg-center overflow-hidden border-t border-[#C6A15B]/30"
             style="background-image: url('https://images.unsplash.com/photo-1519167758481-83f550bb49b3?q=80&w=2000&auto=format&fit=crop');">
        <!-- Deep Obsidian Backdrop -->
        <div class="absolute inset-0 bg-[#171513]/90 backdrop-blur-[2px]"></div>

        <div class="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
                <div class="lg:col-span-8 space-y-6">
                    <span class="text-[11px] uppercase tracking-[0.2em] text-[#C6A15B] block font-semibold font-sans">
                        Riwaj Grand Partner Network
                    </span>
                    <h2 class="font-serif-luxury text-3xl sm:text-5xl font-normal leading-tight text-[#F8F5EF]">
                        Are You a Wedding Hall or Marquee Owner? <br>
                        <span class="italic text-[#C6A15B]">Power Your Banquet with Riwaj Grand.</span>
                    </h2>
                    <p class="text-sm sm:text-base text-stone-300 font-light leading-relaxed max-w-2xl">
                        Manage your entire banquet operation seamlessly on Riwaj Grand. Every hall receives a dedicated public showcase link to share with families, a private Rent Admin workspace, guaranteed single-shift exclusivity, kitchen order slips, and complete expense tracking.
                    </p>

                    <!-- Features Grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1 text-xs text-stone-200 font-sans">
                        <div class="flex items-center gap-2.5">
                            <span class="text-[#C6A15B] font-bold">✓</span>
                            <span>Dedicated Public Showcase for Each Hall</span>
                        </div>
                        <div class="flex items-center gap-2.5">
                            <span class="text-[#C6A15B] font-bold">✓</span>
                            <span>Private Rent Admin Operations Workspace</span>
                        </div>
                        <div class="flex items-center gap-2.5">
                            <span class="text-[#C6A15B] font-bold">✓</span>
                            <span>Guaranteed Shift Exclusivity (Zero Double-Bookings)</span>
                        </div>
                        <div class="flex items-center gap-2.5">
                            <span class="text-[#C6A15B] font-bold">✓</span>
                            <span>Printable Contracts &amp; WhatsApp Guest RSVP</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-4 pt-3">
                        <a href="{{ route('register') }}" class="btn-gold !h-12 !px-8 text-xs font-semibold uppercase tracking-wider">
                            <span>Register Your Hall on Riwaj Grand &rarr;</span>
                        </a>
                        <a href="{{ route('public.about') }}" class="btn-outline-gold !h-12 !px-7 text-xs font-semibold text-white border-white/20">
                            Learn About Partner Benefits
                        </a>
                    </div>
                </div>

                <div class="lg:col-span-4 bg-[#1C1917]/95 border border-[#C6A15B]/35 rounded-2xl p-6 sm:p-8 space-y-4 text-center shadow-xl backdrop-blur-md">
                    <span class="text-[11px] uppercase tracking-[0.16em] text-[#C6A15B] font-semibold block font-sans">Hall Owner Portal</span>
                    <h3 class="font-serif-luxury text-2xl text-white font-normal">Already Listed?</h3>
                    <p class="text-xs text-stone-300 leading-relaxed">
                        Sign in to your Rent Admin dashboard to manage your hall website, calendar shifts, and payments.
                    </p>
                    <a href="{{ route('login') }}" class="btn-obsidian !w-full !h-11 text-xs font-semibold uppercase block hover:border-[#C6A15B] hover:text-[#E8DCBE] transition-all">
                        Sign In as Rent Admin &rarr;
                    </a>
                </div>
            </div>
        </div>
    </section>

</x-layouts.public>
