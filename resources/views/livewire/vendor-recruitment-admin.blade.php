<div class="max-w-7xl mx-auto px-4 py-8 space-y-8">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div><p class="text-[10px] font-mono uppercase tracking-widest text-[#C6A15B]">Recruitment funnel</p><h1 class="font-serif-luxury text-3xl">Vendor applications</h1></div>
        <a href="{{ route('help', ['search' => 'vendor onboarding']) }}" class="btn-outline-gold !h-10 !px-4 text-xs">Onboarding guide</a>
    </div>

    <section class="grid grid-cols-2 md:grid-cols-5 gap-4">
        @foreach(['total' => 'Total', 'pending' => 'Pending', 'onboarding' => 'Onboarding', 'approved' => 'Approved', 'converted' => 'Converted', 'rejected' => 'Rejected'] as $key => $label)
            <div class="border border-stone-200 dark:border-white/10 bg-white dark:bg-[#171513] p-4"><p class="text-[10px] uppercase text-stone-400">{{ $label }}</p><p class="text-2xl mt-2">{{ $report[$key] }}</p></div>
        @endforeach
    </section>

    <section class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <input wire:model.live.debounce.300ms="search" placeholder="Search name, business, email, phone…" class="input-luxury">
        <select wire:model.live="status" class="input-luxury"><option value="ALL">All states</option>@foreach($statuses as $state)<option value="{{ $state }}">{{ $state }}</option>@endforeach</select>
        <a href="{{ route('public.vendor-recruitment') }}" class="btn-gold !h-11 text-center text-xs" target="_blank">Public application form</a>
    </section>

    @forelse($applications as $application)
        <article wire:key="recruitment-{{ $application->id }}" class="border border-stone-200 dark:border-white/10 bg-white dark:bg-[#171513] p-6 space-y-5">
            <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
                <div>
                    <div class="flex flex-wrap gap-2 items-center"><h2 class="font-serif-luxury text-2xl">{{ $application->business_name }}</h2><span class="px-2 py-1 bg-[#C6A15B]/15 text-[#8F7239] text-[10px] font-bold">{{ $application->status }}</span></div>
                    <p class="text-sm mt-1">{{ $application->name }} · {{ $application->email }} · {{ $application->phone }}</p>
                    <p class="text-xs text-stone-500">{{ $application->city }} · {{ $application->vendorCategory?->name ?? 'No category' }} · applied {{ $application->created_at?->format('M d, Y') }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if($application->status === 'PENDING')<button wire:click="setStatus('{{ $application->id }}', 'REVIEWING')" class="btn-outline-gold !h-9 !px-3 text-xs">Review</button>@endif
                    @if(in_array($application->status, ['PENDING','REVIEWING']))<button wire:click="setStatus('{{ $application->id }}', 'ONBOARDING')" class="btn-outline-gold !h-9 !px-3 text-xs">Onboarding</button><button wire:click="setStatus('{{ $application->id }}', 'APPROVED')" class="btn-outline-gold !h-9 !px-3 text-xs">Approve</button>@endif
                    @if($application->status === 'ONBOARDING')<button wire:click="setStatus('{{ $application->id }}', 'APPROVED')" class="btn-outline-gold !h-9 !px-3 text-xs">Approve</button><button wire:click="setStatus('{{ $application->id }}', 'COMPLETED')" class="btn-outline-gold !h-9 !px-3 text-xs">Complete</button>@endif
                    @if($application->status === 'APPROVED')<button wire:click="setStatus('{{ $application->id }}', 'COMPLETED')" class="btn-outline-gold !h-9 !px-3 text-xs">Complete</button>@endif
                    @if($application->status === 'REJECTED')<button wire:click="setStatus('{{ $application->id }}', 'REVIEWING')" class="btn-outline-gold !h-9 !px-3 text-xs">Re-open</button>@endif
                </div>
            </div>

            @if($application->services)<p class="text-sm text-stone-600 dark:text-stone-300"><strong>Services:</strong> {{ $application->services }}</p>@endif
            @if($application->message)<p class="text-sm text-stone-600 dark:text-stone-300"><strong>Application:</strong> {{ $application->message }}</p>@endif
            @if($application->documents)
                <div class="text-xs text-stone-500">
                    <p>{{ count($application->documents) }} private document(s) uploaded</p>
                    <ul class="list-disc pl-5">
                        @foreach($application->documents as $documentIndex => $document)
                            <li>
                                @if(\App\Models\VendorRecruitmentApplication::documentHasVerifiedScan($document))
                                    <a href="{{ route('admin.vendor-recruitment.document', ['application' => $application->id, 'document' => $documentIndex]) }}" class="underline">{{ $document['original_name'] ?? 'Document' }}</a> · scan verified
                                @else
                                    {{ $document['original_name'] ?? 'Document' }} · held for a verified scan
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if($application->document_requirements)<ul class="text-xs text-stone-500 list-disc pl-5">@foreach($application->document_requirements as $requirement)<li>{{ $requirement }}</li>@endforeach</ul>@endif

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div>
                    <label class="text-[10px] uppercase font-bold" for="category-{{ $application->id }}">Category assignment</label>
                    <select id="category-{{ $application->id }}" class="input-luxury w-full mt-2" wire:change="assignCategory('{{ $application->id }}', $event.target.value)">
                        <option value="">No category</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected($application->vendor_category_id === $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="text-[10px] uppercase font-bold" for="tenant-{{ $application->id }}">Converted tenant (verified vendor)</label>
                    <select id="tenant-{{ $application->id }}" class="input-luxury w-full mt-2" wire:change="linkConvertedTenant('{{ $application->id }}', $event.target.value)">
                        <option value="">Not converted</option>
                        @if ($application->convertedTenant && ! $tenants->contains('id', $application->converted_tenant_id))
                            <option value="{{ $application->converted_tenant_id }}" selected>{{ $application->convertedTenant->name }} (current link)</option>
                        @endif
                        @foreach ($tenants as $tenant)
                            <option value="{{ $tenant->id }}" @selected((string) $application->converted_tenant_id === (string) $tenant->id)>{{ $tenant->name }}</option>
                        @endforeach
                    </select>
                    @error('conversion.'.$application->id) <p role="alert" class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    <p class="mt-1 text-xs text-stone-500">Linking records conversion; it does not publish the vendor.</p>
                </div>
                <div>
                    <label class="text-[10px] uppercase font-bold" for="note-{{ $application->id }}">Admin note</label>
                    <input id="note-{{ $application->id }}" class="input-luxury w-full mt-2" wire:model="noteDrafts.{{ $application->id }}" placeholder="Add note" maxlength="2000">
                    @error('noteDrafts.'.$application->id) <p role="alert" class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                    <button type="button" wire:click="addNote('{{ $application->id }}')" class="text-xs mt-2 underline">Save note</button>
                </div>
            </div>

            <div>
                <label class="text-[10px] uppercase font-bold" for="reason-{{ $application->id }}">Rejection reason</label>
                <div class="flex gap-2 mt-2">
                    <input id="reason-{{ $application->id }}" class="input-luxury flex-1" wire:model="rejectionReasons.{{ $application->id }}" maxlength="1000">
                    <button type="button" class="text-red-600 text-xs underline" wire:click="reject('{{ $application->id }}')">Reject</button>
                </div>
                @error('rejectionReasons.'.$application->id) <p role="alert" class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <p class="text-xs text-stone-500">Current admin notes: {{ $application->admin_notes ?: '—' }} @if($application->rejection_reason) · Rejection: {{ $application->rejection_reason }}@endif</p>

            <details><summary class="text-xs font-bold cursor-pointer">Onboarding checklist — {{ $application->profile_completion }}%</summary><div class="grid grid-cols-1 md:grid-cols-2 gap-2 mt-4">@foreach($onboardingItems as $key => $label)<label class="text-sm flex items-center gap-2"><input type="checkbox" @checked((bool)(($application->onboarding_checklist ?? [])[$key] ?? false)) wire:change="toggleOnboarding('{{ $application->id }}', '{{ $key }}', $event.target.checked)"> {{ $label }}</label>@endforeach</div></details>

            <details><summary class="text-xs font-bold cursor-pointer">Audit history</summary><ul class="text-xs text-stone-500 mt-3 space-y-1">@forelse(($application->audit_history ?? []) as $event)<li>{{ $event['at'] ?? '' }} · {{ $event['event'] ?? '' }} · {{ $event['note'] ?? '' }}</li>@empty<li>No recorded changes.</li>@endforelse</ul><p class="text-xs mt-2">Append-only platform audit log also receives recruitment events.</p></details>
        </article>
    @empty
        <div class="p-12 text-center border border-stone-200 dark:border-white/10">No applications match.</div>
    @endforelse

    {{ $applications->links() }}
</div>
