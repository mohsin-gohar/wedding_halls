<div class="mx-auto max-w-3xl space-y-6 px-4 py-8 sm:px-6">
    <header>
        <p class="text-xs font-semibold uppercase tracking-widest text-amber-800 dark:text-amber-300">Vendor ERP</p>
        <h1 class="mt-2 text-2xl font-semibold text-stone-950 dark:text-white">Marketplace directory listing</h1>
        <p class="mt-2 text-sm text-stone-600 dark:text-stone-300">
            This setting controls whether customers discover your vendor profile and eligible halls in the Riwaj Grand marketplace.
        </p>
        <p class="mt-2 text-sm text-stone-600 dark:text-stone-300">
            Hiding your listing removes it and eligible halls from marketplace browsing and the sitemap, but does not cancel bookings or change individual hall publication settings. Individually published hall pages remain public via direct links and may still appear in external search.
        </p>
    </header>

    <section aria-labelledby="listing-status" class="rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-700 dark:bg-stone-900 sm:p-6">
        <h2 id="listing-status" class="text-lg font-semibold text-stone-950 dark:text-white">
            @if($isPublic)
                Published
            @elseif($tenant->marketplace_visible)
                Not currently public
            @elseif($tenant->marketplace_consent_id)
                Pending admin review
            @else
                Not listed
            @endif
        </h2>
        <p class="mt-2 text-sm text-stone-600 dark:text-stone-300">
            @if($isPublic)
                Customers can discover your vendor profile and eligible halls. You can hide your marketplace listing at any time.
            @elseif($tenant->marketplace_visible)
                The directory setting is on, but your account is not currently eligible to appear. You can still turn the setting off.
            @elseif($tenant->marketplace_consent_id)
                You gave permission to show your vendor profile and eligible halls in marketplace browsing. They stay out of the marketplace until an administrator approves publication.
            @else
                Requesting publication gives permission to show your business profile, eligible halls and their public details in the marketplace. They stay out of the marketplace until an administrator approves publication.
            @endif
        </p>
        @if($feedback)
            <p role="status" class="mt-4 text-sm font-medium text-stone-800 dark:text-stone-200">{{ $feedback }}</p>
        @endif
        <div class="mt-5 flex flex-wrap items-center gap-3">
            @if($tenant->marketplace_visible || $tenant->marketplace_consent_id)
                <button type="button" wire:click="withdrawPublication" wire:confirm="Remove your listing from marketplace discovery and withdraw any pending request? Individually published hall pages remain public." wire:loading.attr="disabled" class="rounded-md border border-stone-500 px-4 py-2 text-sm font-semibold text-stone-900 focus-visible:outline-2 focus-visible:outline-offset-2 dark:text-white">
                    {{ $tenant->marketplace_visible ? 'Hide directory listing' : 'Withdraw publication request' }}
                </button>
            @else
                <button type="button" wire:click="requestPublication" wire:confirm="Give permission for your business profile and eligible halls to appear in marketplace browsing after administrator approval?" wire:loading.attr="disabled" class="rounded-md bg-stone-900 px-4 py-2 text-sm font-semibold text-white focus-visible:outline-2 focus-visible:outline-offset-2 dark:bg-amber-200 dark:text-stone-900">
                    Give permission and request publication
                </button>
            @endif
        </div>
    </section>
</div>
