<div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <header class="flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-amber-200/30 bg-stone-950 p-6 text-white sm:p-8">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-amber-200">Fashion &amp; fitting</p>
            <h1 class="mt-2 text-3xl font-semibold">Garment catalog</h1>
            <p class="mt-2 max-w-2xl text-sm text-stone-300">Internal reference codes and descriptions for fittings. These garments are not public listings.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('vendor.measurement-templates') }}" class="rounded-lg border border-amber-200/50 px-4 py-2 text-sm font-semibold">Measurement templates</a>
            @if ($canWrite)
                <button type="button" x-data x-bind:disabled="false" disabled wire:click="start" class="rounded-lg bg-amber-200 px-4 py-2 text-sm font-semibold text-stone-950">New garment</button>
            @endif
        </div>
    </header>

    @if ($feedback)
        <p role="status" class="rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-950">{{ $feedback }}</p>
    @endif

    @if ($editing)
        <form wire:submit="save" class="space-y-4 rounded-2xl border border-stone-200 bg-white p-5 text-stone-900">
            <h2 class="text-xl font-semibold">{{ $editingId ? 'Edit garment' : 'New garment' }}</h2>
            <div class="grid gap-3 sm:grid-cols-[1fr_2fr]">
                <label class="grid gap-1 text-sm font-semibold">
                    Reference code
                    <input wire:model="code" maxlength="32" type="text" required @readonly($editingId) class="min-w-0 rounded-lg border border-stone-300 p-2 font-normal" placeholder="e.g. BRIDAL-001">
                    <span class="text-xs font-normal text-stone-600">Letters, numbers, dots, dashes or underscores. The code stays fixed after saving.</span>
                    @error('code') <span role="alert" class="text-red-800">{{ $message }}</span> @enderror
                </label>
                <label class="grid content-start gap-1 text-sm font-semibold">
                    Garment name
                    <input wire:model="name" maxlength="120" type="text" required class="min-w-0 rounded-lg border border-stone-300 p-2 font-normal">
                    @error('name') <span role="alert" class="text-red-800">{{ $message }}</span> @enderror
                </label>
            </div>
            <label class="grid gap-1 text-sm font-semibold">
                Internal reference notes (optional)
                <textarea wire:model="notes" maxlength="500" rows="3" class="rounded-lg border border-stone-300 p-2 font-normal" placeholder="Garment style or material notes"></textarea>
                @error('notes') <span role="alert" class="text-red-800">{{ $message }}</span> @enderror
            </label>
            <div class="flex flex-wrap gap-3">
                <button type="submit" wire:loading.attr="disabled" wire:target="save" class="rounded-lg bg-stone-900 px-4 py-2 font-semibold text-white">Save garment</button>
                <button type="button" wire:click="close" class="rounded-lg border border-stone-300 px-4 py-2">Cancel</button>
            </div>
        </form>
    @endif

    <section aria-label="Catalog entries" class="space-y-4">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($items as $item)
                <article wire:key="garment-{{ $item->id }}" class="min-w-0 space-y-3 rounded-xl border border-stone-200 bg-white p-4 text-stone-900">
                    <div>
                        <h2 class="break-words text-lg font-semibold">{{ $item->name }}</h2>
                        <p class="break-words text-sm text-stone-600">{{ $item->code }}{{ $item->archived_at ? ' · Archived' : ' · Active' }}</p>
                    </div>
                    @if ($item->notes)
                        <p class="whitespace-pre-line break-words text-sm text-stone-700">{{ $item->notes }}</p>
                    @endif
                    @if ($canWrite)
                        <div class="flex flex-wrap gap-2">
                            @if ($item->archived_at)
                                <button type="button" wire:click="changeArchive({{ $item->id }}, false)" class="rounded-lg border border-stone-300 px-3 py-1.5 text-sm">Restore</button>
                            @else
                                <button type="button" wire:click="start({{ $item->id }})" class="rounded-lg border border-stone-300 px-3 py-1.5 text-sm">Edit</button>
                                <button type="button" wire:click="changeArchive({{ $item->id }}, true)" wire:confirm="Archive this garment? Past measurements will not change." class="rounded-lg border border-stone-300 px-3 py-1.5 text-sm">Archive</button>
                            @endif
                        </div>
                    @endif
                </article>
            @empty
                <p class="rounded-xl border border-stone-200 bg-white p-5 text-stone-700 md:col-span-2 xl:col-span-3">No garments in this catalog yet.</p>
            @endforelse
        </div>
        {{ $items->links() }}
    </section>
</div>
