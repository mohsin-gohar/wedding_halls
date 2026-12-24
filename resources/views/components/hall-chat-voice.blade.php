@props(['messageId', 'available' => false, 'width' => '260px'])
@if($available)
    <audio controls preload="none" class="w-full h-8" style="max-width: {{ $width }};" src="{{ route('hall-chat.voice', ['message' => $messageId]) }}">
        Your browser does not support audio playback.
    </audio>
@else
    <p class="text-xs italic">Voice note unavailable.</p>
@endif
