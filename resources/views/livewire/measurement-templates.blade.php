<div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <header class="flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-amber-200/30 bg-stone-950 p-6 text-white sm:p-8">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-amber-200">Fashion &amp; fitting</p>
            <h1 class="mt-2 text-3xl font-semibold">Measurement templates</h1>
            <p class="mt-2 max-w-2xl text-sm text-stone-300">Build reusable garment measurements and save the exact version used for each fitting.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($canSeeCatalog)
                <a href="{{ route('vendor.garment-catalog') }}" class="rounded-lg border border-amber-200/50 px-4 py-2 text-sm font-semibold">Garment catalog</a>
            @endif
            @if ($canWrite)
                <button type="button" x-data x-bind:disabled="false" disabled wire:click="startTemplate" class="rounded-lg bg-amber-200 px-4 py-2 font-semibold text-stone-950">New template</button>
            @endif
        </div>
    </header>

    @if ($feedback)
        <p role="status" class="rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-950">{{ $feedback }}</p>
    @endif

    @if ($editing)
        <form wire:submit="publish" class="space-y-4 rounded-2xl border border-stone-200 bg-white p-5 text-stone-900">
            <div>
                <h2 class="text-xl font-semibold">{{ $editingId ? 'Publish a new version' : 'New measurement template' }}</h2>
                <p class="text-sm text-stone-600">Published versions and existing booking records are kept unchanged.</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-[2fr_1fr]">
                <label class="grid gap-1 text-sm font-semibold">
                    Garment or template name
                    <input type="text" wire:model="name" maxlength="120" required class="rounded-lg border border-stone-300 p-2 font-normal" placeholder="Bridal lehenga">
                    @error('name') <span role="alert" class="text-red-800">{{ $message }}</span> @enderror
                </label>
                <label class="grid gap-1 text-sm font-semibold">
                    Unit
                    <select wire:model="unit" class="rounded-lg border border-stone-300 p-2 font-normal">
                        <option value="cm">Centimeters (cm)</option>
                        <option value="in">Inches (in)</option>
                    </select>
                    @error('unit') <span role="alert" class="text-red-800">{{ $message }}</span> @enderror
                </label>
            </div>
            <fieldset class="space-y-3">
                <legend class="font-semibold">Measurement fields</legend>
                @error('fields') <p role="alert" class="text-sm text-red-800">{{ $message }}</p> @enderror
                @foreach ($fields as $index => $field)
                    <div wire:key="measurement-field-{{ $index }}" class="flex flex-wrap items-start gap-3">
                        <label class="grid min-w-40 flex-1 gap-1 text-sm">
                            Field {{ $loop->iteration }}
                            <input type="text" wire:model="fields.{{ $index }}.label" maxlength="80" required class="rounded-lg border border-stone-300 p-2" placeholder="e.g. Waist">
                            @error('fields.'.$index.'.label') <span role="alert" class="text-red-800">{{ $message }}</span> @enderror
                        </label>
                        <label class="mt-6 flex items-center gap-2 text-sm">
                            <input type="checkbox" wire:model="fields.{{ $index }}.required"> Required
                        </label>
                        @if (count($fields) > 1)
                            <button type="button" wire:click="removeField({{ $index }})" class="mt-5 rounded-lg border border-stone-300 px-3 py-1.5 text-sm" aria-label="Remove field {{ $loop->iteration }}">Remove</button>
                        @endif
                    </div>
                @endforeach
                @if (count($fields) < 20)
                    <button type="button" wire:click="addField" class="rounded-lg border border-stone-300 px-3 py-1.5 text-sm">Add field</button>
                @endif
            </fieldset>
            <div class="flex flex-wrap gap-3">
                <button type="submit" wire:loading.attr="disabled" wire:target="publish" class="rounded-lg bg-stone-900 px-4 py-2 font-semibold text-white">Publish version</button>
                <button type="button" wire:click="closeForm" class="rounded-lg border border-stone-300 px-4 py-2">Cancel</button>
            </div>
        </form>
    @endif

    @if ($capture)
        <form wire:submit="saveMeasurements" class="space-y-4 rounded-2xl border border-stone-200 bg-white p-5 text-stone-900">
            <div>
                <h2 class="text-xl font-semibold">Record {{ $capture->name }} measurements</h2>
                <p class="text-sm text-stone-600">Version {{ $capture->version }} · {{ $capture->unit }}</p>
            </div>
            <label class="grid gap-1 text-sm font-semibold">
                Booking reference
                <input type="text" wire:model="bookingReference" maxlength="40" required list="measurement-booking-options" class="rounded-lg border border-stone-300 p-2 font-normal" placeholder="Select a recent booking or enter its reference">
                <datalist id="measurement-booking-options">
                    @foreach ($bookingOptions as $booking)
                        <option value="{{ $booking->booking_reference }}">{{ $booking->event_name }}</option>
                    @endforeach
                </datalist>
                @error('bookingReference') <span role="alert" class="text-red-800">{{ $message }}</span> @enderror
            </label>
            <label class="grid gap-1 text-sm font-semibold">
                Garment catalog code (optional)
                <input type="text" wire:model="garmentCode" maxlength="32" list="measurement-garment-options" class="rounded-lg border border-stone-300 p-2 font-normal" placeholder="Select a garment or enter its code">
                <datalist id="measurement-garment-options">
                    @foreach ($garmentOptions as $garment)
                        <option value="{{ $garment->code }}">{{ $garment->name }}</option>
                    @endforeach
                </datalist>
                @error('garmentCode') <span role="alert" class="text-red-800">{{ $message }}</span> @enderror
            </label>
            @error('measurements') <p role="alert" class="text-sm text-red-800">{{ $message }}</p> @enderror
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($capture->fields as $index => $field)
                    <label class="grid gap-1 text-sm font-semibold">
                        {{ $field['label'] }} ({{ $capture->unit }}){{ $field['required'] ? '' : ' — optional' }}
                        <input type="number" inputmode="decimal" min="0.001" max="100000" step="0.001" wire:model="measurements.{{ $index }}" @required($field['required']) class="rounded-lg border border-stone-300 p-2 font-normal">
                        @error('measurements.'.$index) <span role="alert" class="text-red-800">{{ $message }}</span> @enderror
                    </label>
                @endforeach
            </div>
            <div class="flex flex-wrap gap-3">
                <button type="submit" wire:loading.attr="disabled" wire:target="saveMeasurements" class="rounded-lg bg-stone-900 px-4 py-2 font-semibold text-white">Save measurements</button>
                <button type="button" wire:click="closeForm" class="rounded-lg border border-stone-300 px-4 py-2">Cancel</button>
            </div>
        </form>
    @endif

    <section aria-label="Saved templates" class="space-y-4">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($templates as $template)
                @php($version = $template->currentVersion)
                <article wire:key="measurement-template-{{ $template->id }}" class="flex flex-col gap-3 rounded-xl border border-stone-200 bg-white p-4 text-stone-900">
                    <div>
                        <h2 class="text-lg font-semibold">{{ $version->name }}</h2>
                        <p class="text-sm text-stone-600">v{{ $version->version }} · {{ count($version->fields) }} fields · {{ $version->unit }}{{ $template->archived_at ? ' · Archived' : '' }}</p>
                    </div>
                    <ul class="flex flex-wrap gap-1.5 text-xs text-stone-700">
                        @foreach ($version->fields as $field)
                            <li class="rounded-full bg-stone-100 px-2 py-1">{{ $field['label'] }}</li>
                        @endforeach
                    </ul>
                    @if ($canWrite)
                        <div class="mt-auto flex flex-wrap gap-2">
                            @if ($template->archived_at)
                                <button type="button" wire:click="restore({{ $template->id }})" class="rounded-lg border border-stone-300 px-3 py-1.5 text-sm">Restore</button>
                            @else
                                @if ($canCapture)
                                    <button type="button" x-data x-bind:disabled="false" disabled wire:click="startCapture({{ $template->id }})" class="rounded-lg bg-stone-900 px-3 py-1.5 text-sm text-white">Record fitting</button>
                                @endif
                                <button type="button" wire:click="editTemplate({{ $template->id }})" class="rounded-lg border border-stone-300 px-3 py-1.5 text-sm">Edit template</button>
                                <button type="button" wire:click="archive({{ $template->id }})" class="rounded-lg border border-stone-300 px-3 py-1.5 text-sm">Archive</button>
                            @endif
                        </div>
                    @endif
                </article>
            @empty
                <p class="rounded-xl border border-dashed border-stone-300 bg-white p-6 text-stone-700 md:col-span-2 xl:col-span-3">No saved measurement templates yet.</p>
            @endforelse
        </div>

        {{ $templates->links() }}
    </section>
</div>
