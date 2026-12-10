<div>
    @auth
        @if(auth()->user()->isCustomer())
            <button type="button" wire:click="toggle"
                    aria-pressed="{{ $isFavorite ? 'true' : 'false' }}"
                    aria-label="{{ $isFavorite ? 'Remove from favorites' : 'Save to favorites' }}"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 border text-[10px] font-bold uppercase tracking-wider transition
                        {{ $isFavorite ? 'border-[#C6A15B] bg-[#C6A15B]/15 text-[#8F7239] dark:text-[#C6A15B]' : 'border-[#E7E5E4] dark:border-white/15 text-stone-500 dark:text-stone-300 hover:border-[#C6A15B] hover:text-[#C6A15B]' }}">
                <svg class="w-3.5 h-3.5" fill="{{ $isFavorite ? 'currentColor' : 'none' }}" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                <span>{{ $isFavorite ? 'Saved' : 'Save' }}</span>
            </button>
        @endif
    @else
        <a href="{{ route('customer.login') }}" class="inline-flex items-center gap-1.5 px-2.5 py-1.5 border border-[#E7E5E4] dark:border-white/15 text-[10px] font-bold uppercase tracking-wider text-stone-500 dark:text-stone-300 hover:border-[#C6A15B] hover:text-[#C6A15B] transition">
            Sign in to save
        </a>
    @endauth
</div>
