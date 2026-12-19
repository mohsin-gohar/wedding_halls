@php
    $mayEdit = $canManageProofs && $record->status !== 'cancelled' && !in_array($selected->status, ['CANCELLED', 'DECLINED'], true);
    $currentApproval = $record->printProofVersions->first(fn ($proof) => $proof->approved_at !== null);
@endphp
<section class="mt-3 space-y-3 rounded-xl border border-[#C6A15B]/25 bg-[#C6A15B]/5 p-3" aria-labelledby="proof-title-{{ $record->id }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h4 id="proof-title-{{ $record->id }}" class="font-semibold text-sm">Private proof files</h4>
            <p class="text-xs text-stone-600 dark:text-stone-300">Vendor staff only. Each revision keeps its own file and approval history.</p>
        </div>
        @if($mayEdit && $proofRecordId !== $record->id)
            <button type="button" wire:click="selectProofRecord({{ $record->id }})" class="btn-gold !h-9 !px-3 text-xs">Add version</button>
        @endif
    </div>

    @if($mayEdit && $proofRecordId === $record->id)
        <form wire:submit="uploadProof" x-data="{ proofReady: false }"
              x-on:livewire-upload-start="proofReady = false"
              x-on:livewire-upload-finish="proofReady = true"
              x-on:livewire-upload-error="proofReady = false"
              x-on:livewire-upload-cancel="proofReady = false" class="space-y-2">
            <label for="proof-file-{{ $record->id }}" class="block text-sm">Select a PDF, PNG or JPEG (up to 10 MB)</label>
            <input id="proof-file-{{ $record->id }}" type="file" wire:model="proofFile" accept=".pdf,.png,.jpg,.jpeg" class="block w-full text-sm">
            <button type="submit" x-bind:disabled="!proofReady" class="btn-gold !h-9 !px-3 text-xs disabled:opacity-50">Upload proof</button>
            <span wire:loading wire:target="proofFile,uploadProof" role="status" class="text-xs">Uploading or checking the file…</span>
        </form>
    @endif

    <ul class="space-y-2">
        @forelse($record->printProofVersions as $proof)
            <li wire:key="proof-version-{{ $proof->id }}" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-stone-300/40 p-2 dark:border-white/15">
                <span class="min-w-0 break-all text-sm">
                    V{{ $proof->version }} · {{ $proof->original_name }}
                    @if($currentApproval?->id === $proof->id)
                        <span class="ml-1 text-xs font-semibold text-emerald-700 dark:text-emerald-300">Current approval</span>
                    @elseif($proof->approved_at)
                        <span class="ml-1 text-xs text-stone-500 dark:text-stone-300">Previously approved</span>
                    @endif
                </span>
                <span class="flex items-center gap-3 text-xs">
                    <a href="{{ route('vendor.print-proof.download', $proof->id) }}" class="underline">Download V{{ $proof->version }}</a>
                    @if($mayEdit && $loop->first && !$proof->approved_at)
                        <button type="button" wire:click="approveProof({{ $record->id }}, '{{ $proof->id }}')" class="btn-gold !h-8 !px-3">Approve V{{ $proof->version }}</button>
                    @endif
                </span>
            </li>
        @empty
            <li class="text-xs text-stone-500">No proof files have been uploaded.</li>
        @endforelse
    </ul>
</section>
