<div class="py-12 bg-[#F8F5EF] dark:bg-[#171513] text-[#171513] dark:text-[#F8F5EF] min-h-screen">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-12">

        <!-- Header -->
        <div class="border-b border-[#E7E5E4] dark:border-white/10 pb-8 space-y-3">
            <div class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#8F7239]">
                <span>Legal &amp; Compliance</span>
                <span>·</span>
                <span>Riwaj Grand</span>
            </div>
            <h1 class="font-serif-luxury text-4xl sm:text-5xl text-[#171513] dark:text-white font-normal">
                {{ $title }}
            </h1>
            <p class="text-stone-600 dark:text-stone-400 text-xs font-mono uppercase tracking-wider">
                Template published for owner &amp; qualified legal review · Not legal advice
            </p>
        </div>

        <!-- Section Navigation Tabs -->
        <div class="flex flex-wrap items-center gap-3 border-b border-[#E7E5E4] dark:border-white/10 pb-4 text-xs font-bold uppercase tracking-wider">
            <a href="{{ route('public.policies.terms') }}" class="px-3.5 py-1.5 transition bg-white dark:bg-[#171513] text-stone-700 dark:text-stone-300 border border-[#E7E5E4] dark:border-white/10 hover:bg-[#F8F5EF] dark:hover:bg-white/10">Terms</a>
            <a href="{{ route('public.policies.privacy') }}" class="px-3.5 py-1.5 transition bg-white dark:bg-[#171513] text-stone-700 dark:text-stone-300 border border-[#E7E5E4] dark:border-white/10 hover:bg-[#F8F5EF] dark:hover:bg-white/10">Privacy</a>
            <a href="{{ route('public.policies.cancellation') }}" class="px-3.5 py-1.5 transition bg-white dark:bg-[#171513] text-stone-700 dark:text-stone-300 border border-[#E7E5E4] dark:border-white/10 hover:bg-[#F8F5EF] dark:hover:bg-white/10">Cancellation &amp; Refund</a>
            <a href="{{ route('public.policies.vendor-agreement') }}" class="px-3.5 py-1.5 transition bg-white dark:bg-[#171513] text-stone-700 dark:text-stone-300 border border-[#E7E5E4] dark:border-white/10 hover:bg-[#F8F5EF] dark:hover:bg-white/10">Vendor Agreement</a>
            <a href="{{ route('public.policies.commission-policy') }}" class="px-3.5 py-1.5 transition bg-white dark:bg-[#171513] text-stone-700 dark:text-stone-300 border border-[#E7E5E4] dark:border-white/10 hover:bg-[#F8F5EF] dark:hover:bg-white/10">Commission Policy</a>
            <a href="{{ route('public.policies.subscription-terms') }}" class="px-3.5 py-1.5 transition bg-white dark:bg-[#171513] text-stone-700 dark:text-stone-300 border border-[#E7E5E4] dark:border-white/10 hover:bg-[#F8F5EF] dark:hover:bg-white/10">Subscription Terms</a>
            <a href="{{ route('public.policies.customer-booking-terms') }}" class="px-3.5 py-1.5 transition bg-white dark:bg-[#171513] text-stone-700 dark:text-stone-300 border border-[#E7E5E4] dark:border-white/10 hover:bg-[#F8F5EF] dark:hover:bg-white/10">Customer Booking Terms</a>
        </div>

        <!-- Content Body -->
        <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/10 p-8 sm:p-12 shadow-sm text-xs sm:text-sm text-stone-700 dark:text-stone-300 space-y-6 leading-relaxed">
            @foreach($sections as $i => $section)
                <section class="space-y-2">
                    <h3 class="font-serif-luxury text-xl text-[#171513] dark:text-white font-bold">{{ $i + 1 }}. {{ $section['title'] }}</h3>
                    <p>{{ $section['body'] }}</p>
                </section>
            @endforeach
        </div>
    </div>
</div>
