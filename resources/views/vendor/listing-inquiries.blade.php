<x-layouts.app title="Hall Page Inquiries — Vendor ERP">
    <section class="max-w-5xl mx-auto px-4 py-8 space-y-6">
        <header>
            <p class="text-xs uppercase tracking-widest font-semibold">Venue CRM</p>
            <h1 class="text-2xl font-semibold">Hall page inquiries</h1>
            <p class="text-sm mt-2">Inquiries saved by visitors of your hall pages. Review their message and contact details. These are not bookings, and no notification delivery is implied.</p>
        </header>
        <form method="GET" action="{{ route('vendor.listing-inquiries') }}" class="flex flex-wrap items-end gap-3">
            <div>
                <label for="inquiry-hall" class="block text-sm font-medium">Hall</label>
                <select name="hall" id="inquiry-hall" class="rounded border px-3 py-2 dark:bg-stone-900">
                    <option value="">All halls</option>
                    @foreach($halls as $hall)
                        <option value="{{ $hall->id }}" @selected($hallId === $hall->id)>{{ $hall->name }}</option>
                    @endforeach
                </select>
            </div>
            <button class="rounded bg-stone-900 text-white dark:bg-amber-200 dark:text-stone-900 px-4 py-2" type="submit">Filter</button>
            <a class="underline text-sm py-2" href="{{ route('vendor.listing-inquiries') }}">Clear filter</a>
        </form>
        @forelse($inquiries as $inquiry)
            <article class="rounded-xl border border-stone-300 dark:border-white/20 p-5 space-y-2">
                <div class="flex flex-wrap justify-between gap-2">
                    <h2 class="font-semibold">{{ $inquiry->hall->name }}</h2>
                    <time datetime="{{ $inquiry->created_at?->toIso8601String() }}" class="text-sm">{{ $inquiry->created_at?->utc()->format('Y-m-d H:i') }} UTC</time>
                </div>
                <dl class="grid sm:grid-cols-2 gap-2 text-sm">
                    <div><dt class="font-semibold">Name</dt><dd class="break-words">{{ $inquiry->name }}</dd></div>
                    <div><dt class="font-semibold">Phone</dt><dd class="break-words">{{ $inquiry->phone }}</dd></div>
                    <div><dt class="font-semibold">Email</dt><dd class="break-words">{{ $inquiry->email ?: 'Not provided' }}</dd></div>
                    <div><dt class="font-semibold">Status</dt><dd>{{ $inquiry->status }}</dd></div>
                </dl>
                <p class="font-semibold text-sm">Message</p>
                <p class="whitespace-pre-wrap break-words text-sm">{{ $inquiry->message }}</p>
            </article>
        @empty
            <p>No hall page inquiries in this selection.</p>
        @endforelse
        {{ $inquiries->links() }}
    </section>
</x-layouts.app>
