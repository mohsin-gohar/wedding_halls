<div class="max-w-5xl mx-auto px-4 py-12 space-y-10">
    <section class="space-y-4 text-center">
        <p class="text-[10px] font-mono uppercase tracking-widest text-[#C6A15B]">Grow with Riwaj Grand</p>
        <h1 class="font-serif-luxury text-4xl">Vendor recruitment</h1>
        <p class="text-sm text-stone-500 max-w-2xl mx-auto leading-relaxed">Photography, catering, decoration, beauty, planning, transport, rentals, printing, fashion, cakes, entertainment, hospitality, event services and wedding-hall vendors can apply. Approval never bypasses verification, RBAC, subscription or marketplace visibility.</p>
        <div class="flex flex-wrap justify-center gap-3">
            <a href="{{ route('register') }}" class="btn-gold !h-11 !px-5 text-xs">Register vendor account</a>
            <a href="{{ route('help', ['search' => 'vendor onboarding']) }}" class="btn-outline-gold !h-11 !px-5 text-xs">Vendor onboarding guide</a>
        </div>
    </section>

    <section class="grid grid-cols-1 md:grid-cols-3 gap-4">
        @foreach(['Apply' => 'Submit verifiable business details.', 'Review' => 'Platform administrators check documents and category.', 'Onboard' => 'Complete profile, services, portfolio and existing verification.'] as $title => $text)
            <div class="border border-stone-200 dark:border-white/10 bg-white dark:bg-[#171513] p-5"><h2 class="font-bold mb-2">{{ $title }}</h2><p class="text-sm text-stone-500">{{ $text }}</p></div>
        @endforeach
    </section>

    @if($isSubmitted)
        <div role="status" class="border border-emerald-500/40 bg-emerald-500/10 p-5 text-emerald-700 dark:text-emerald-300 space-y-2">
            <p class="font-semibold">Application submitted.</p>
            <p class="text-sm">This does not create an account, listing, or payment. If you register a vendor account, use the same email so the reviewer can match it to your application.</p>
        </div>
    @else
        <form wire:submit="submit" class="border border-stone-200 dark:border-white/10 bg-white dark:bg-[#171513] p-6 space-y-5">
            <h2 class="font-serif-luxury text-2xl">Vendor application</h2>
            @if($error)<div class="border border-red-500/40 bg-red-500/10 p-4 text-sm text-red-600">{{ $error }}</div>@endif

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div><label class="block text-xs font-bold mb-2">Contact name *</label><input wire:model="name" maxlength="100" class="input-luxury w-full"><p class="text-xs text-red-600">@error('name'){{ $message }}@enderror</p></div>
                <div><label class="block text-xs font-bold mb-2">Business name *</label><input wire:model="businessName" maxlength="150" class="input-luxury w-full"><p class="text-xs text-red-600">@error('businessName'){{ $message }}@enderror</p></div>
                <div><label class="block text-xs font-bold mb-2">Email *</label><input type="email" wire:model="email" maxlength="150" class="input-luxury w-full"><p class="text-xs text-red-600">@error('email'){{ $message }}@enderror</p></div>
                <div><label class="block text-xs font-bold mb-2">Phone *</label><input type="tel" wire:model="phone" maxlength="25" class="input-luxury w-full"><p class="text-xs text-red-600">@error('phone'){{ $message }}@enderror</p></div>
                <div><label class="block text-xs font-bold mb-2">City</label><input wire:model="city" maxlength="80" class="input-luxury w-full"></div>
                <div><label class="block text-xs font-bold mb-2">Vendor category</label><select wire:model.live="vendorCategoryId" class="input-luxury w-full"><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></div>
            </div>

            <div><label class="block text-xs font-bold mb-2">Services / packages</label><textarea wire:model="services" rows="3" maxlength="3000" class="input-luxury w-full"></textarea></div>
            <div><label class="block text-xs font-bold mb-2">Business details / requested support</label><textarea wire:model="message" rows="4" maxlength="3000" class="input-luxury w-full"></textarea></div>

            @if($documentScannerConfigured)
            <div><label class="block text-xs font-bold mb-2">Supporting documents (optional, private; JPG/PNG/PDF, max 5 × 5 MB)</label><input type="file" wire:model="documents" multiple accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="w-full text-sm"><p class="text-xs text-stone-500">Files are malware-scanned and kept private.</p></div>
            @else
                <p class="text-xs text-stone-500">Document uploads are temporarily paused. You can still submit your application without attachments.</p>
            @endif
            @if($documents !== [])
                <button type="button" wire:click="$set('documents', [])" class="text-xs underline">Remove attachments and continue without them</button>
            @endif
            <p class="text-xs text-red-600">@error('documents.*'){{ $message }}@enderror</p>

            <!-- Honeypot field; hidden from real applicants, checked server-side. -->
            <div style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden;" aria-hidden="true"><label>Website</label><input wire:model="websiteHoneypot" name="website_honeypot" tabindex="-1" autocomplete="off"></div>

            <button type="submit" class="btn-gold !h-11 !px-6 text-xs" wire:loading.attr="disabled">Submit application</button>
        </form>
    @endif
</div>
