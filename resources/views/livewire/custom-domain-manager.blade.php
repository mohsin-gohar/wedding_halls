<div class="max-w-3xl mx-auto px-4 py-8 space-y-6">
    <div><h1 class="font-serif-luxury text-3xl">Custom domain</h1><p class="text-sm text-stone-500 mt-2">Repository-side domain reservation for eligible vendors. Real DNS, TLS, server routing and verification remain external steps.</p></div>
    @if(! $hasCustomDomain)<div class="border border-amber-500/40 bg-amber-500/10 p-4 text-sm">Your current plan does not include custom domains. Server-side checks will reject provisioning.</div>@endif
    @if($feedback)<div class="border border-emerald-500/40 bg-emerald-500/10 p-4 text-sm">{{ $feedback }}</div>@endif
    @if($error)<div class="border border-red-500/40 bg-red-500/10 p-4 text-sm">{{ $error }}</div>@endif
    <form wire:submit="requestDomain" class="space-y-4"><input wire:model="domain" type="text" placeholder="www.example.com" maxlength="255" class="input-luxury w-full"><p class="text-xs text-red-600">@error('domain'){{ $message }}@enderror</p><button class="btn-gold !h-11 !px-5 text-xs" type="submit" @disabled(! $hasCustomDomain)>Reserve domain</button></form>
    <div class="border-t pt-5"><p class="text-sm">Reserved: <strong>{{ $tenant->custom_domain ?? 'None' }}</strong></p><p class="text-xs text-stone-500">Verified at: {{ $tenant->custom_domain_verified_at?->format('M d, Y H:i') ?? 'Not verified' }}</p><button wire:click="revokeDomain" class="text-red-600 text-xs underline mt-3" @disabled(! $tenant->custom_domain)>Revoke</button></div>
</div>
