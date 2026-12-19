@props(['src' => null, 'hallName'])

@if(filled($src))
    <img src="{{ $src }}"
         alt="{{ $hallName }}"
         data-use-venue-image-fallback
         loading="lazy"
         decoding="async"
         class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105">
@else
    <div class="flex h-full w-full flex-col items-center justify-center gap-2 bg-[#171513] px-4 py-8 text-center text-[#E8DCBE]">
        <img src="{{ asset('images/riwaj-grand-mark.svg') }}" alt="" class="h-12 w-12 sm:h-14 sm:w-14" loading="lazy">
        <span class="text-xs uppercase tracking-wider">Photos coming soon</span>
    </div>
@endif
