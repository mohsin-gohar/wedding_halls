<div class="max-w-6xl mx-auto px-4 py-10 space-y-8">
    <section class="space-y-3">
        <p class="text-[10px] font-mono uppercase tracking-widest text-[#C6A15B]">Riwaj Grand</p>
        <h1 class="font-serif-luxury text-4xl">Help Center</h1>
        <p class="text-sm text-stone-500 max-w-2xl">Search practical guides for customers, vendors, subscription cash payments, wedding planning and administration. Links go only to real application routes.</p>
    </section>

    <section class="grid grid-cols-1 md:grid-cols-[1fr_220px_auto] gap-3 items-end">
        <div><label for="help-search" class="block text-xs font-bold mb-2">Search guides &amp; FAQs</label><input id="help-search" wire:model.live.debounce.300ms="search" type="search" placeholder="e.g. checklist, referral, subscription cash" class="input-luxury w-full"></div>
        <div><label for="help-category" class="block text-xs font-bold mb-2">Category</label><select id="help-category" wire:model.live="category" class="input-luxury w-full"><option value="ALL">All</option>@foreach($categories as $helpCategory)<option value="{{ $helpCategory }}">{{ $helpCategory }}</option>@endforeach</select></div>
        <a href="{{ auth()->check() ? route('support.center') : route('public.contact') }}" class="btn-gold !h-11 !px-5 text-xs" wire:navigate>Contact support</a>
    </section>

    <section class="space-y-4">
        <h2 class="font-serif-luxury text-2xl">Guides</h2>
        @forelse($articles as $article)
            <article class="border border-stone-200 dark:border-white/10 bg-white dark:bg-[#171513] p-5 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3"><div><p class="text-[10px] uppercase tracking-wider text-[#8F7239]">{{ $article['category'] }}</p><h3 class="font-serif-luxury text-xl">{{ $article['title'] }}</h3><p class="text-sm text-stone-500 mt-1">{{ $article['summary'] }}</p></div><a href="{{ route($article['route'] ?? 'home') }}" class="btn-outline-gold !h-9 !px-4 text-xs shrink-0">Open</a></div>
                <p class="text-sm leading-relaxed text-stone-600 dark:text-stone-300">{{ $article['body'] }}</p>
                @if(! empty($article['keywords']))<p class="text-[11px] text-stone-400">{{ implode(' · ', $article['keywords']) }}</p>@endif
            </article>
        @empty
            <div class="border border-stone-200 dark:border-white/10 p-10 text-center text-stone-500">No guides match your search.</div>
        @endforelse
    </section>

    <section class="space-y-4">
        <h2 class="font-serif-luxury text-2xl">Frequently asked questions</h2>
        @forelse($faqs as $faq)
            <details class="border border-stone-200 dark:border-white/10 bg-white dark:bg-[#171513] p-4"><summary class="font-bold cursor-pointer">{{ $faq['question'] }}</summary><p class="text-sm text-stone-500 mt-3 leading-relaxed">{{ $faq['answer'] }}</p></details>
        @empty
            <p class="text-sm text-stone-500">No FAQs match your search.</p>
        @endforelse
    </section>
</div>
