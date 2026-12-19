<div class="max-w-7xl mx-auto px-4 sm:px-8 py-6 space-y-6 font-sans">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[#E7E5E4] dark:border-white/10">
        <div>
            <span class="text-[10px] font-mono font-bold uppercase tracking-[0.2em] text-[#8F7239] dark:text-[#C6A15B]">{{ $tenant->vendorCategory?->name ?? 'Vendor' }} Operations</span>
            <h1 class="font-serif-luxury text-2xl sm:text-3xl text-[#171513] dark:text-white font-normal mt-0.5">
                {{ $workflow['label'] ?? 'Category Operations' }}
            </h1>
            <p class="text-xs text-stone-500 dark:text-stone-400 mt-1">Category-specific operational stages, staff assignment and scheduling. Every action is tenant-scoped and permission-checked.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($module = \App\Support\VendorOperationsModules::navigation(auth()->user()))
                <a href="{{ route($module['route']) }}" class="btn-gold !h-9 !px-3 text-xs">{{ $module['label'] }}</a>
            @endif
            <span class="px-3 py-1 text-[10px] font-mono font-bold uppercase tracking-wider rounded-full bg-[#C6A15B]/15 text-[#8F7239] dark:text-[#C6A15B]">{{ $tenant->name }}</span>
        </div>
    </div>

    @if(! $workflow)
        <div class="border border-dashed border-[#C6A15B]/40 p-8 text-center text-sm text-stone-500 dark:text-stone-400">
            This business category has no category-specific workflow. Wedding halls use the dedicated hall ERP.
        </div>
    @else
        @if($feedbackMessage)
            <div class="p-3 border border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 text-xs">{{ $feedbackMessage }}</div>
        @endif
        @if($errorMessage)
            <div class="p-3 border border-red-500/40 bg-red-500/10 text-red-700 dark:text-red-300 text-xs">{{ $errorMessage }}</div>
        @endif

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
            <!-- Booking queue -->
            <div class="xl:col-span-2 border border-[#E7E5E4] dark:border-white/10">
                <div class="px-4 py-3 border-b border-[#E7E5E4] dark:border-white/10 flex items-center justify-between">
                    <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500">Booking Queue ({{ $bookings->count() }})</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F8F5EF] dark:bg-[#171513] text-[10px] font-mono uppercase tracking-wider text-[#6F6863] dark:text-[#C6A15B]">
                            <tr>
                                <th class="p-3">Reference</th>
                                <th class="p-3">Client</th>
                                <th class="p-3">Event date</th>
                                <th class="p-3">Stage</th>
                                <th class="p-3">Assigned</th>
                                <th class="p-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E7E5E4] dark:divide-white/10">
                            @forelse($bookings as $booking)
                                <tr class="hover:bg-[#F8F5EF] dark:hover:bg-white/5">
                                    <td class="p-3 font-mono">{{ $booking->booking_reference }}</td>
                                    <td class="p-3">{{ $booking->customer?->name ?? '-' }}</td>
                                    <td class="p-3 whitespace-nowrap">{{ $booking->event_date?->format('d M Y') ?? '-' }}</td>
                                    <td class="p-3">
                                        @if($booking->workflow_stage)
                                            <span class="px-1.5 py-0.5 text-[10px] font-bold rounded bg-[#C6A15B]/15 text-[#8F7239] dark:text-[#C6A15B]">{{ $workflow['stage_labels'][$booking->workflow_stage] ?? $booking->workflow_stage }}</span>
                                        @else
                                            <span class="text-stone-400 text-[10px]">{{ $workflow['stage_labels'][$workflow['stages'][0]] ?? 'Not started' }}</span>
                                        @endif
                                    </td>
                                    <td class="p-3">{{ $booking->assignedStaff?->name ?? '-' }}</td>
                                    <td class="p-3 text-right">
                                        <button type="button" wire:click="openBooking('{{ $booking->id }}')" class="tbtn tbtn-dark text-[10px]">Manage</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="p-8 text-center text-stone-400">No service bookings yet for this business.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Selected booking operations -->
            <div class="border border-[#E7E5E4] dark:border-white/10 p-5 space-y-4">
                <h2 class="font-mono text-xs uppercase tracking-wider text-stone-500">Manage Booking</h2>

                @if(! $selected)
                    <p class="text-xs text-stone-400">Select a booking from the queue to update its operational stage, assignee or schedule.</p>
                @else
                    <div class="space-y-1 text-xs">
                        <p class="font-bold text-[#171513] dark:text-white">{{ $selected->booking_reference }}</p>
                        <p class="text-stone-500">{{ $selected->event_name }}</p>
                        <p class="text-stone-500">Client: {{ $selected->customer?->name ?? '-' }}</p>
                    </div>

                    <div>
                        <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Workflow stage</label>
                        <select wire:model="stageInput" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2">
                            <option value="">Select stage...</option>
                            @foreach($workflow['stages'] as $stage)
                                <option value="{{ $stage }}">{{ $workflow['stage_labels'][$stage] ?? $stage }}</option>
                            @endforeach
                        </select>
                        <button type="button" wire:click="updateStage" class="mt-2 btn-gold !h-8 !px-4 text-[10px] font-bold font-mono">Update Stage</button>
                    </div>

                    <div>
                        <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Assigned staff</label>
                        <select wire:model="assigneeInput" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2">
                            <option value="">Unassigned</option>
                            @foreach($staff as $member)
                                <option value="{{ $member->id }}">{{ $member->name }}</option>
                            @endforeach
                        </select>
                        <button type="button" wire:click="updateAssignee" class="mt-2 tbtn tbtn-dark text-[10px]">Save Assignee</button>
                    </div>

                    <div>
                        <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Scheduled at</label>
                        <input type="datetime-local" wire:model="scheduledInput" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2">
                        <button type="button" wire:click="updateSchedule" class="mt-2 tbtn tbtn-dark text-[10px]">Save Schedule</button>
                    </div>

                    @if(! empty($recordTypes))
                        <div class="border-t border-[#E7E5E4] dark:border-white/10 pt-4 space-y-3">
                            <div>
                                <h3 class="font-mono text-[10px] uppercase tracking-wider text-stone-500">Category Records</h3>
                                <p class="text-[10px] text-stone-400 mt-1">Real operational records for this category (dispatch, inspections, fittings, proofs, check-ins, etc.).</p>
                            </div>

                            <div class="space-y-2">
                                <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Record type</label>
                                <select wire:model.live="recordTypeInput" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2">
                                    <option value="">Select record type...</option>
                                    @foreach($recordTypes as $rt)
                                        <option value="{{ $rt['type'] }}">{{ $rt['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="space-y-2">
                                <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Title</label>
                                <input type="text" wire:model="recordTitleInput" placeholder="e.g. Vehicle #12 dispatch / Room 204 / Proof v2" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2">
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Status</label>
                                    <select wire:model="recordStatusInput" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2">
                                        <option value="open">Open</option>
                                        <option value="in_progress">In progress</option>
                                        <option value="done">Done</option>
                                        <option value="cancelled">Cancelled</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Scheduled</label>
                                    <input type="datetime-local" wire:model="recordScheduledInput" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2">
                                </div>
                            </div>

                            <div>
                                <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Assigned staff</label>
                                <select wire:model="recordAssigneeInput" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2">
                                    <option value="">Unassigned</option>
                                    @foreach($staff as $member)
                                        <option value="{{ $member->id }}">{{ $member->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            @php
                                $selectedType = collect($recordTypes)->firstWhere('type', $recordTypeInput);
                            @endphp
                            @if($selectedType && ! empty($selectedType['fields']))
                                <div class="grid grid-cols-1 gap-2">
                                    @foreach($selectedType['fields'] as $field)
                                        <div>
                                            <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">{{ str($field)->replace('_', ' ')->title() }}</label>
                                            <input type="text" wire:model="recordMetaInput.{{ $field }}" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2">
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            <div>
                                <label class="block text-[10px] uppercase tracking-wider text-stone-500 mb-1 font-mono">Notes</label>
                                <textarea wire:model="recordNotesInput" rows="2" class="w-full bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-xs px-3 py-2"></textarea>
                            </div>

                            <button type="button" wire:click="addRecord" class="btn-gold !h-8 !px-4 text-[10px] font-bold font-mono">Add Record</button>
                        </div>

                        <div class="border-t border-[#E7E5E4] dark:border-white/10 pt-4 space-y-2">
                            <h3 class="font-mono text-[10px] uppercase tracking-wider text-stone-500">Saved Records ({{ $records->count() }})</h3>
                            @error('proofFile')
                                <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                            @enderror
                            @forelse($records as $record)
                                <div wire:key="operation-record-{{ $record->id }}" class="border border-[#E7E5E4] dark:border-white/10 p-3 space-y-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <p class="text-xs font-semibold text-[#171513] dark:text-white">{{ $record->title }}</p>
                                            <p class="text-[10px] text-stone-500 font-mono">{{ $record->record_type }} · {{ $record->status }}</p>
                                        </div>
                                        <select wire:change="updateRecordStatus({{ $record->id }}, $event.target.value)" class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/15 text-[10px] px-2 py-1">
                                            @foreach(['open','in_progress','done','cancelled'] as $s)
                                                <option value="{{ $s }}" @selected($record->status === $s)>{{ $s }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @if($record->scheduled_at)
                                        <p class="text-[10px] text-stone-500">Scheduled: {{ $record->scheduled_at->format('d M Y H:i') }}</p>
                                    @endif
                                    @if($record->assignee)
                                        <p class="text-[10px] text-stone-500">Assigned: {{ $record->assignee->name }}</p>
                                    @endif
                                    @if(! empty($record->meta))
                                        <div class="text-[10px] text-stone-500 space-y-0.5">
                                            @foreach($record->meta as $k => $v)
                                                @if($v !== null && $v !== '')
                                                    <div><span class="font-mono">{{ str($k)->replace('_',' ') }}:</span> {{ $v }}</div>
                                                @endif
                                            @endforeach
                                        </div>
                                    @endif
                                    @if($record->notes)
                                        <p class="text-[10px] text-stone-500">Notes: {{ $record->notes }}</p>
                                    @endif
                                    @if($canViewProofs && $record->record_type === 'print_proof' && $record->category_slug === 'invitations-printing')
                                        @include('livewire.partials.print-proof-versions')
                                    @endif
                                </div>
                            @empty
                                <p class="text-[10px] text-stone-400">No records yet for this booking.</p>
                            @endforelse
                        </div>
                    @endif
                @endif
            </div>
        </div>
    @endif
</div>
