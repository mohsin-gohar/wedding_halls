@if(\App\Support\Turnstile::enabled())
    <div class="space-y-2">
        @if(\App\Support\Turnstile::ready())
            <div wire:ignore data-turnstile data-sitekey="{{ config('services.turnstile.site_key') }}" data-action="{{ $action }}">
                <div data-turnstile-widget></div>
                <input type="hidden" name="turnstile_token" data-turnstile-token value="">
            </div>
        @else
            <p class="text-sm text-red-600" role="alert">Security verification is temporarily unavailable. Please contact support.</p>
        @endif
        @error('turnstileToken')
            <p class="text-sm text-red-600" role="alert">{{ $message }}</p>
        @enderror
    </div>
@endif
