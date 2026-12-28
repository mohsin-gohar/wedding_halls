<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-8">
    <!-- Header -->
    <div class="bg-[#171513] text-white border border-[#C6A15B]/50 p-6 sm:p-8 flex flex-col md:flex-row md:items-center md:justify-between gap-6 shadow-xl">
        <div class="space-y-2">
            <div class="inline-flex items-center gap-2 px-2.5 py-0.5 border border-[#C6A15B]/50 bg-[#C6A15B]/10 text-[#E8DCBE] text-[10px] font-mono uppercase tracking-widest font-bold">
                💍 My Wedding Planner
            </div>
            <h1 class="font-serif-luxury text-3xl sm:text-4xl font-normal">
                Event Workspace
            </h1>
            <p class="text-xs text-stone-300 font-sans max-w-2xl leading-relaxed">
                Plan every function of your wedding in one place — Mehndi, Baraat, Walima, Nikkah or corporate events — with your vendor shortlist, checklist and budget.
            </p>
        </div>

        <button wire:click="openCreateEventModal" class="btn-gold !h-10 !px-5 text-xs font-bold uppercase font-mono shadow-md">
            + New Event
        </button>
    </div>

    @if($feedbackMessage)
        <div class="p-4 bg-[#171513]/90 border border-[#C6A15B]/60 text-[#C6A15B] text-xs font-semibold shadow-md">
            ✓ {{ $feedbackMessage }}
        </div>
    @endif

    @if($errorMessage)
        <div class="p-4 bg-[#171513]/90 border border-[#C6A15B]/60 text-[#F8F5EF] text-xs font-semibold shadow-md">
            ⚠️ {{ $errorMessage }}
        </div>
    @endif

    <!-- Parent wedding + multi-function progress -->
    <section class="space-y-4" aria-label="Multi-function weddings">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="font-serif-luxury text-xl text-[#171513] dark:text-white">Weddings &amp; functions</h2>
                <p class="text-xs text-stone-500 dark:text-stone-400 font-sans">Group Mehndi, Baraat, Walima, Nikkah and other functions under one wedding. Each function keeps its own date, venue, guests, budget, checklist, vendors and bookings.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($selectedWeddingId)
                    <button type="button" wire:click="clearWedding" class="btn-outline-gold !h-9 !px-4 text-[10px] font-mono uppercase">All events</button>
                    <button type="button" wire:click="openCreateEventModal" class="btn-outline-gold !h-9 !px-4 text-[10px] font-mono uppercase">+ Function</button>
                @endif
                <a href="{{ route('help', ['search' => 'multi-function wedding']) }}" class="btn-outline-gold !h-9 !px-4 text-[10px] font-mono uppercase">Help</a>
                <button type="button" wire:click="openCreateWeddingModal" class="btn-gold !h-9 !px-4 text-[10px] font-mono uppercase">+ Wedding</button>
            </div>
        </div>

        @if($this->weddings->isEmpty())
            <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-6 text-center shadow-sm">
                <p class="text-sm text-stone-600 dark:text-stone-300">Create a parent wedding, then add each function under it.</p>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                @foreach($this->weddings as $wedding)
                    <button type="button" wire:click="selectWedding('{{ $wedding->id }}')" class="text-left bg-white dark:bg-[#171513] border {{ $selectedWeddingId === $wedding->id ? 'border-[#C6A15B]' : 'border-[#E7E5E4] dark:border-[#C6A15B]/30' }} p-5 shadow-sm hover:border-[#C6A15B] transition">
                        <span class="text-[10px] font-mono uppercase tracking-widest text-[#8F7239] dark:text-[#C6A15B] font-bold">Wedding</span>
                        <h3 class="font-serif-luxury text-lg text-[#171513] dark:text-white truncate">{{ $wedding->name }}</h3>
                        <p class="text-xs text-stone-500 dark:text-stone-400 font-sans">{{ $wedding->wedding_date?->format('M d, Y') ?? 'Date to be decided' }}@if($wedding->city) · {{ $wedding->city }}@endif</p>
                        <p class="text-[11px] text-stone-500 dark:text-stone-400 mt-3">{{ $wedding->events_count }} functions</p>
                    </button>
                @endforeach
            </div>
        @endif

        @if($this->selectedWedding)
            @php($wedding = $this->selectedWedding)
            @php($progress = $this->weddingProgress)
            <div class="bg-white dark:bg-[#171513] border border-[#C6A15B]/40 p-6 shadow-sm space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                    <div>
                        <h3 class="font-serif-luxury text-2xl text-[#171513] dark:text-white">{{ $wedding->name }}</h3>
                        <p class="text-xs text-stone-500 dark:text-stone-400 font-sans">{{ $wedding->venue_text }}@if($wedding->venue_text && $wedding->guest_count) · @endif @if($wedding->guest_count){{ $wedding->guest_count }} guests @endif</p>
                    </div>
                    <span class="px-3 py-1 bg-[#C6A15B]/15 text-[#8F7239] dark:text-[#C6A15B] text-[11px] font-mono uppercase tracking-widest font-bold">{{ $progress['functions_done'] ?? 0 }}/{{ $progress['functions_total'] ?? 0 }} functions</span>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
                    <div><span class="block text-stone-400 uppercase tracking-wider">Tasks</span><strong class="text-lg text-[#171513] dark:text-white">{{ $progress['tasks_done'] ?? 0 }}/{{ $progress['tasks_total'] ?? 0 }}</strong><span class="block text-stone-500">{{ $progress['tasks_percent'] ?? 0 }}%</span></div>
                    <div><span class="block text-stone-400 uppercase tracking-wider">Planned</span><strong class="text-lg text-[#171513] dark:text-white">PKR {{ number_format($progress['planned_total'] ?? 0) }}</strong></div>
                    <div><span class="block text-stone-400 uppercase tracking-wider">Actual</span><strong class="text-lg text-[#171513] dark:text-white">PKR {{ number_format($progress['actual_total'] ?? 0) }}</strong></div>
                    <div><span class="block text-stone-400 uppercase tracking-wider">Wedding budget</span><strong class="text-lg text-[#171513] dark:text-white">PKR {{ number_format($progress['wedding_budget'] ?? 0) }}</strong></div>
                </div>
                <div class="h-2 bg-stone-200 dark:bg-white/10"><div class="h-2 bg-[#C6A15B]" style="width: {{ max(0, min(100, $progress['tasks_percent'] ?? 0)) }}%"></div></div>

                @if($this->selectedWeddingEvents->isEmpty())
                    <p class="text-sm text-stone-500 dark:text-stone-400">No functions yet for this wedding.</p>
                @else
                    <div class="divide-y divide-[#E7E5E4] dark:divide-white/10">
                        @foreach($this->selectedWeddingEvents as $fn)
                            <div class="py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <button type="button" wire:click="selectEvent('{{ $fn->id }}')" class="text-left text-sm font-bold text-[#171513] dark:text-white hover:underline">{{ $fn->name }} <span class="text-xs font-normal text-stone-500">{{ $fn->event_date?->format('M d, Y') ?? 'Date TBD' }}</span></button>
                                <span class="text-xs text-stone-500">{{ $fn->tasks_count }} tasks · {{ $fn->vendors_count }} vendors · {{ $fn->bookings_count }} bookings</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
        <!-- Event list -->
        <div class="lg:col-span-4 space-y-4">
            <h2 class="font-serif-luxury text-xl text-[#171513] dark:text-white">My Events</h2>

            @if($this->events->isEmpty())
                <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-8 text-center shadow-sm">
                    <p class="text-sm text-stone-600 dark:text-stone-300">No events yet. Create your first function to start planning.</p>
                    <button wire:click="openCreateEventModal" class="btn-gold mt-5 !h-10 !px-5 text-xs font-bold uppercase font-mono">
                        + New Event
                    </button>
                </div>
            @else
                @foreach($this->events as $event)
                    <button type="button"
                        wire:click="selectEvent('{{ $event->id }}')"
                        class="w-full text-left bg-white dark:bg-[#171513] border {{ $selectedEventId === $event->id ? 'border-[#C6A15B]' : 'border-[#E7E5E4] dark:border-[#C6A15B]/30' }} p-5 shadow-sm hover:border-[#C6A15B] transition">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <span class="text-[10px] font-mono uppercase tracking-widest text-[#8F7239] dark:text-[#C6A15B] font-bold">
                                    {{ str_replace('_', ' ', $event->event_type) }}
                                </span>
                                <h3 class="font-serif-luxury text-lg text-[#171513] dark:text-white truncate">{{ $event->name }}</h3>
                                <p class="text-xs text-stone-500 dark:text-stone-400 font-sans">
                                    {{ $event->event_date?->format('M d, Y') ?? 'Date to be decided' }}
                                    @if($event->city) · {{ $event->city }} @endif
                                </p>
                            </div>
                            <span class="px-2 py-0.5 bg-[#171513] dark:bg-[#C6A15B] text-white dark:text-[#171513] text-[10px] font-mono uppercase tracking-widest font-bold shrink-0">
                                {{ $event->status }}
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-4 mt-3 text-[11px] text-stone-500 dark:text-stone-400 font-sans">
                            <span>{{ $event->bookings_count }} bookings</span>
                            <span>{{ $event->vendors_count }} vendors</span>
                            <span>{{ $event->tasks_count }} tasks</span>
                        </div>
                    </button>
                @endforeach
            @endif
        </div>

        <!-- Event detail -->
        <div class="lg:col-span-8 space-y-6">
            @if(! $this->selectedEvent)
                <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-12 text-center shadow-sm">
                    <h3 class="font-serif-luxury text-2xl text-[#171513] dark:text-white mb-2">Select an event</h3>
                    <p class="text-sm text-stone-600 dark:text-stone-300">Choose one of your events to see its vendors, checklist, bookings and budget.</p>
                </div>
            @else
                @php($event = $this->selectedEvent)
                @php($budget = $this->eventBudget)

                <!-- Detail header -->
                <div class="bg-white dark:bg-[#171513] border border-[#C6A15B]/40 p-6 shadow-sm dark:shadow-xl">
                    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
                        <div>
                            <span class="text-[10px] font-mono uppercase tracking-widest text-[#8F7239] dark:text-[#C6A15B] font-bold">{{ str_replace('_', ' ', $event->event_type) }}</span>
                            <h2 class="font-serif-luxury text-2xl sm:text-3xl text-[#171513] dark:text-white">{{ $event->name }}</h2>
                            <p class="text-xs text-stone-600 dark:text-stone-300 font-sans mt-1">
                                {{ $event->event_date?->format('M d, Y') ?? 'Date to be decided' }}
                                @if($event->venue_text) · {{ $event->venue_text }} @endif
                                @if($event->guest_count) · {{ $event->guest_count }} guests @endif
                            </p>
                            <span class="inline-block mt-2 px-2 py-0.5 bg-[#C6A15B]/15 text-[#8F7239] dark:text-[#C6A15B] text-[10px] font-mono uppercase tracking-widest font-bold">
                                Status: {{ str_replace('_', ' ', $event->status) }}
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button wire:click="openEditEventModal('{{ $event->id }}')" class="btn-outline-gold !h-9 !px-4 text-[10px] font-mono uppercase">Edit</button>
                            <button wire:click="deleteEvent('{{ $event->id }}')" wire:confirm="Remove this event? Linked bookings are kept but detached." class="btn-outline-gold !h-9 !px-4 text-[10px] font-mono uppercase">Remove</button>
                        </div>
                    </div>

                    <!-- Budget strip -->
                    <dl class="grid grid-cols-2 sm:grid-cols-4 gap-4 mt-6 pt-6 border-t border-[#E7E5E4] dark:border-white/10">
                        <div>
                            <dt class="text-[10px] uppercase tracking-wider font-semibold text-stone-400 font-mono">Quoted</dt>
                            <dd class="font-serif-luxury text-xl text-[#171513] dark:text-white">{{ number_format($budget['quoted']) }} <span class="text-xs font-sans text-stone-500">PKR</span></dd>
                        </div>
                        <div>
                            <dt class="text-[10px] uppercase tracking-wider font-semibold text-stone-400 font-mono">Paid</dt>
                            <dd class="font-serif-luxury text-xl text-emerald-600 dark:text-emerald-400">{{ number_format($budget['paid']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-[10px] uppercase tracking-wider font-semibold text-stone-400 font-mono">Outstanding</dt>
                            <dd class="font-serif-luxury text-xl text-amber-600 dark:text-amber-400">{{ number_format($budget['outstanding']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-[10px] uppercase tracking-wider font-semibold text-stone-400 font-mono">Checklist</dt>
                            <dd class="font-serif-luxury text-xl text-[#171513] dark:text-white">{{ $budget['task_done'] }}<span class="text-xs font-sans text-stone-500">/{{ $budget['task_total'] }}</span></dd>
                        </div>
                    </dl>
                </div>

                <!-- Vendors -->
                <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-6 shadow-sm dark:shadow-xl">
                    <h3 class="font-serif-luxury text-xl text-[#171513] dark:text-white mb-4">Vendor shortlist</h3>

                    @if($this->eventVendors->isEmpty())
                        <p class="text-sm text-stone-500 dark:text-stone-400 font-sans">No vendors shortlisted yet.</p>
                    @else
                        <div class="space-y-3">
                            @foreach($this->eventVendors as $row)
                                <div class="flex flex-wrap items-center justify-between gap-3 border border-[#E7E5E4] dark:border-white/10 bg-[#F8F5EF] dark:bg-[#1C1917] p-4">
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold text-[#171513] dark:text-white">{{ $row->tenant?->name ?? 'Vendor' }}</p>
                                        <p class="text-[11px] text-stone-500 dark:text-stone-400 font-sans">
                                            {{ $row->tenant?->vendorCategory?->name ?? 'Service vendor' }}
                                            @if($row->booking) · {{ $row->booking->booking_reference }} @endif
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <select wire:change="updateVendorStatus('{{ $row->id }}', $event.target.value)" class="input-luxury !py-1.5 !text-[11px] w-auto">
                                            @foreach(['SHORTLISTED', 'REQUESTED', 'DROPPED'] as $status)
                                                <option value="{{ $status }}" @selected($row->status === $status)>{{ ucfirst(strtolower($status)) }}</option>
                                            @endforeach
                                        </select>
                                        <button wire:click="detachVendor('{{ $row->id }}')" class="btn-outline-gold !h-8 !px-3 text-[10px] font-mono uppercase">Remove</button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div class="mt-5 pt-5 border-t border-[#E7E5E4] dark:border-white/10">
                        <label for="add-vendor" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-2">Add a vendor from the marketplace</label>
                        <div class="flex flex-wrap items-center gap-2">
                            <select id="add-vendor" class="input-luxury flex-1 min-w-[200px] text-sm">
                                @foreach($this->marketplaceVendors as $vendor)
                                    <option value="{{ $vendor->id }}">{{ $vendor->name }} — {{ $vendor->vendorCategory?->name ?? 'Vendor' }}</option>
                                @endforeach
                            </select>
                            <button wire:click="attachVendor($el.querySelector('#add-vendor').value)" class="btn-gold !h-10 !px-5 text-[11px] font-mono uppercase">Shortlist</button>
                        </div>
                        @if($this->marketplaceVendors->isEmpty())
                            <p class="text-xs text-stone-500 dark:text-stone-400 font-sans mt-2">Every marketplace vendor is already on this shortlist.</p>
                        @endif
                    </div>
                </div>

                <!-- Tasks -->
                <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-6 shadow-sm dark:shadow-xl">
                    <h3 class="font-serif-luxury text-xl text-[#171513] dark:text-white mb-4">Checklist</h3>

                    @if($this->eventTasks->isEmpty())
                        <p class="text-sm text-stone-500 dark:text-stone-400 font-sans">No tasks yet — add your first planning step.</p>
                    @else
                        <ul class="space-y-2">
                            @foreach($this->eventTasks as $task)
                                <li class="flex items-center justify-between gap-3 border-b border-[#E7E5E4] dark:border-white/10 pb-2">
                                    <button type="button" wire:click="toggleTask('{{ $task->id }}')" class="flex items-center gap-3 text-left flex-1">
                                        <span class="w-4 h-4 border {{ $task->status === 'DONE' ? 'bg-[#C6A15B] border-[#C6A15B]' : 'border-stone-400' }} inline-block shrink-0"></span>
                                        <span class="text-sm font-sans {{ $task->status === 'DONE' ? 'line-through text-stone-400' : 'text-[#171513] dark:text-white' }}">{{ $task->title }}</span>
                                        @if($task->due_date)
                                            <span class="text-[10px] font-mono uppercase tracking-wider text-stone-400">{{ $task->due_date->format('M d') }}</span>
                                        @endif
                                    </button>
                                    <button wire:click="deleteTask('{{ $task->id }}')" class="text-[10px] font-mono uppercase text-stone-400 hover:text-red-600">Remove</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <form wire:submit="addTask" class="mt-5 pt-5 border-t border-[#E7E5E4] dark:border-white/10 flex flex-wrap items-end gap-3">
                        <div class="flex-1 min-w-[200px]">
                            <label for="task-title" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">New task</label>
                            <input id="task-title" type="text" wire:model="taskTitle" placeholder="e.g. Confirm menu tasting date" class="input-luxury w-full text-sm">
                            @error('taskTitle') <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="task-due" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Due date</label>
                            <input id="task-due" type="date" wire:model="taskDueDate" class="input-luxury text-sm">
                        </div>
                        <button type="submit" class="btn-gold !h-10 !px-5 text-[11px] font-mono uppercase">Add Task</button>
                    </form>
                </div>

                <!-- Budget line items: planned vs actual -->
                <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-6 shadow-sm dark:shadow-xl">
                    <div class="flex items-center justify-between gap-3 flex-wrap mb-4">
                        <h3 class="font-serif-luxury text-xl text-[#171513] dark:text-white">Budget line items</h3>
                        <div class="text-xs text-stone-500 font-sans">Planned <strong>PKR {{ number_format($budget['line_planned']) }}</strong> · Actual <strong>PKR {{ number_format($budget['line_actual']) }}</strong> · Variance <strong>PKR {{ number_format($budget['line_variance']) }}</strong></div>
                    </div>

                    @if($this->eventBudgetLines->isEmpty())
                        <p class="text-sm text-stone-500 dark:text-stone-400 font-sans">No budget line items yet.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs font-sans">
                                <thead class="text-[10px] uppercase tracking-wider text-stone-400 font-mono">
                                    <tr><th class="py-2 pr-3">Category</th><th class="py-2 pr-3">Item</th><th class="py-2 pr-3">Planned</th><th class="py-2 pr-3">Actual</th><th class="py-2 pr-3">Variance</th><th class="py-2">Action</th></tr>
                                </thead>
                                <tbody class="divide-y divide-[#E7E5E4] dark:divide-white/10">
                                    @foreach($this->eventBudgetLines as $line)
                                        <tr>
                                            <td class="py-2 pr-3"><input type="text" value="{{ $line->category }}" aria-label="Category for {{ $line->name }}" wire:change="updateBudgetLine('{{ $line->id }}', 'category', $event.target.value)" class="input-luxury !py-1 !text-xs w-28"></td>
                                            <td class="py-2 pr-3"><input type="text" value="{{ $line->name }}" aria-label="Item name for {{ $line->name }}" wire:change="updateBudgetLine('{{ $line->id }}', 'name', $event.target.value)" class="input-luxury !py-1 !text-xs w-36"></td>
                                            <td class="py-2 pr-3"><input type="number" min="0" step="0.01" value="{{ $line->planned_amount }}" aria-label="Planned amount (PKR) for {{ $line->name }}" wire:change="updateBudgetLine('{{ $line->id }}', 'planned_amount', $event.target.value)" class="input-luxury !py-1 !text-xs w-28"></td>
                                            <td class="py-2 pr-3"><input type="number" min="0" step="0.01" value="{{ $line->actual_amount }}" aria-label="Actual amount (PKR) for {{ $line->name }}" wire:change="updateBudgetLine('{{ $line->id }}', 'actual_amount', $event.target.value)" class="input-luxury !py-1 !text-xs w-28"></td>
                                            <td class="py-2 pr-3 {{ $line->variance() >= 0 ? 'text-emerald-600' : 'text-red-600' }}">PKR {{ number_format($line->variance()) }}</td>
                                            <td class="py-2"><button type="button" wire:click="deleteBudgetLine('{{ $line->id }}')" class="text-[10px] font-mono uppercase text-stone-400 hover:text-red-600">Remove</button></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <form wire:submit="addBudgetLine" class="mt-5 pt-5 border-t border-[#E7E5E4] dark:border-white/10 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <input type="text" wire:model="budgetLineName" aria-label="Budget item name" placeholder="e.g. Catering" class="input-luxury text-sm" required>
                        <input type="text" wire:model="budgetLineCategory" aria-label="Budget category" placeholder="Category" class="input-luxury text-sm" required>
                        <input type="number" min="0" step="0.01" wire:model="budgetLinePlanned" aria-label="Planned amount (PKR)" placeholder="Planned PKR" class="input-luxury text-sm">
                        <input type="number" min="0" step="0.01" wire:model="budgetLineActual" aria-label="Actual amount (PKR)" placeholder="Actual PKR" class="input-luxury text-sm">
                        <input type="text" wire:model="budgetLineNotes" aria-label="Budget notes" placeholder="Notes (optional)" class="input-luxury text-sm sm:col-span-2">
                        <button type="submit" class="btn-gold !h-10 !px-5 text-[11px] font-mono uppercase sm:col-span-2">Add budget line</button>
                        @error('budgetLineName') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
                        @error('budgetLinePlanned') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
                        @error('budgetLineActual') <p class="text-[11px] text-red-600">{{ $message }}</p> @enderror
                    </form>
                </div>

                <!-- Checklist templates -->
                <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-6 shadow-sm dark:shadow-xl">
                    <h3 class="font-serif-luxury text-xl text-[#171513] dark:text-white mb-4">Checklist templates</h3>
                    @if($this->checklistTemplates->isEmpty())
                        <p class="text-sm text-stone-500 dark:text-stone-400 font-sans">Save the current checklist as a reusable template.</p>
                    @else
                        <ul class="space-y-2">
                            @foreach($this->checklistTemplates as $template)
                                <li class="flex flex-wrap items-center justify-between gap-2 border-b border-[#E7E5E4] dark:border-white/10 pb-2">
                                    <span class="text-sm text-[#171513] dark:text-white">{{ $template->name }} <span class="text-xs text-stone-500">({{ $template->items->count() }} items)</span></span>
                                    <span class="flex items-center gap-2">
                                        <button type="button" wire:click="applyChecklistTemplate('{{ $template->id }}')" class="btn-outline-gold !h-8 !px-3 text-[10px] font-mono uppercase">Apply</button>
                                        <button type="button" wire:click="deleteChecklistTemplate('{{ $template->id }}')" class="text-[10px] font-mono uppercase text-stone-400 hover:text-red-600">Remove</button>
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <form wire:submit="saveChecklistTemplate" class="mt-5 pt-5 border-t border-[#E7E5E4] dark:border-white/10 flex flex-wrap items-end gap-3">
                        <input type="text" wire:model="checklistTemplateName" placeholder="Template name" class="input-luxury flex-1 min-w-[200px] text-sm" required>
                        <button type="submit" class="btn-gold !h-10 !px-5 text-[11px] font-mono uppercase">Save current checklist</button>
                    </form>
                </div>

                <!-- Saved function-level vendor comparisons -->
                <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-6 shadow-sm dark:shadow-xl">
                    <h3 class="font-serif-luxury text-xl text-[#171513] dark:text-white mb-4">Saved vendor comparisons</h3>
                    @if($this->savedComparisons->isEmpty())
                        <p class="text-sm text-stone-500 dark:text-stone-400 font-sans">Shortlist up to four vendors, then save a comparison for this function.</p>
                    @else
                        <ul class="space-y-2">
                            @foreach($this->savedComparisons as $comparison)
                                <li class="flex flex-wrap items-center justify-between gap-2 border-b border-[#E7E5E4] dark:border-white/10 pb-2">
                                    <a href="{{ $this->comparisonUrl($comparison->tenant_ids) }}" class="text-sm font-bold text-[#8F7239] dark:text-[#C6A15B] hover:underline">{{ $comparison->name }} ({{ count($comparison->tenant_ids) }} vendors)</a>
                                    <button type="button" wire:click="deleteSavedComparison('{{ $comparison->id }}')" class="text-[10px] font-mono uppercase text-stone-400 hover:text-red-600">Remove</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <form wire:submit="saveVendorComparison" class="mt-5 pt-5 border-t border-[#E7E5E4] dark:border-white/10 flex flex-wrap items-end gap-3">
                        <input type="text" wire:model="comparisonName" placeholder="Comparison name" class="input-luxury flex-1 min-w-[200px] text-sm" required>
                        <button type="submit" class="btn-gold !h-10 !px-5 text-[11px] font-mono uppercase">Save comparison</button>
                    </form>
                    @error('comparisonName') <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>

                <!-- Bookings -->
                <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-[#C6A15B]/30 p-6 shadow-sm dark:shadow-xl">
                    <div class="flex items-start justify-between gap-3 flex-wrap mb-4">
                        <div>
                            <h3 class="font-serif-luxury text-xl text-[#171513] dark:text-white">Bookings on this event</h3>
                            <p class="text-xs text-stone-500 dark:text-stone-400 font-sans mt-1">Service bookings you’ve made (direct or via accepted quotations) linked to this function.</p>
                        </div>
                    </div>

                    @if($this->eventBookings->isEmpty())
                        <p class="text-sm text-stone-500 dark:text-stone-400 font-sans">No service bookings linked yet. Link one of your existing bookings below, or book vendors from the marketplace.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs font-sans">
                                <thead class="text-[10px] uppercase tracking-wider text-stone-400 font-mono">
                                    <tr>
                                        <th class="py-2 pr-4">Reference</th>
                                        <th class="py-2 pr-4">Vendor</th>
                                        <th class="py-2 pr-4">Amount</th>
                                        <th class="py-2 pr-4">Status</th>
                                        <th class="py-2 pr-4">Payment</th>
                                        <th class="py-2">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#E7E5E4] dark:divide-white/10">
                                    @foreach($this->eventBookings as $booking)
                                        <tr>
                                            <td class="py-2 pr-4 font-mono text-[11px] text-[#8F7239] dark:text-[#C6A15B]">{{ $booking->booking_reference }}</td>
                                            <td class="py-2 pr-4">
                                                <span class="text-[#171513] dark:text-white">{{ $booking->tenant?->name ?? '—' }}</span>
                                                <span class="block text-[10px] text-stone-500 dark:text-stone-400">{{ $booking->vendorCategory?->name ?? 'Service' }}</span>
                                            </td>
                                            <td class="py-2 pr-4 text-[#171513] dark:text-white">PKR {{ number_format((float) $booking->quoted_amount, 0) }}</td>
                                            <td class="py-2 pr-4">{{ str_replace('_', ' ', $booking->status) }}</td>
                                            <td class="py-2 pr-4">{{ str_replace('_', ' ', $booking->payment_status) }}</td>
                                            <td class="py-2">
                                                <button type="button" wire:click="unlinkBooking('{{ $booking->id }}')" class="text-[10px] font-mono uppercase text-stone-400 hover:text-red-600">Unlink</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <div class="mt-5 pt-5 border-t border-[#E7E5E4] dark:border-white/10">
                        <label for="link-booking" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-2">Link an existing booking</label>
                        @if($this->unlinkedBookings->isEmpty())
                            <p class="text-xs text-stone-500 dark:text-stone-400 font-sans">No unlinked service bookings. <a href="{{ route('public.vendors') }}" class="text-[#8F7239] dark:text-[#C6A15B] font-semibold hover:underline">Book a vendor</a> or <a href="{{ route('customer.dashboard') }}" class="text-[#8F7239] dark:text-[#C6A15B] font-semibold hover:underline">accept a quotation</a> first.</p>
                        @else
                            <div class="flex flex-wrap items-center gap-2">
                                <select id="link-booking" class="input-luxury flex-1 min-w-[240px] text-sm">
                                    @foreach($this->unlinkedBookings as $ub)
                                        <option value="{{ $ub->id }}">
                                            {{ $ub->booking_reference }} — {{ $ub->tenant?->name ?? 'Vendor' }} (PKR {{ number_format((float) $ub->quoted_amount, 0) }}, {{ str_replace('_', ' ', $ub->status) }})
                                        </option>
                                    @endforeach
                                </select>
                                <button type="button" wire:click="linkBooking($el.querySelector('#link-booking').value)" class="btn-gold !h-10 !px-5 text-[11px] font-mono uppercase">Link</button>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- Parent wedding modal -->
    @if($showWeddingModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-modal="true" role="dialog" aria-labelledby="wedding-modal-title">
            <div class="absolute inset-0 bg-[#171513]/70 backdrop-blur-sm" wire:click="closeWeddingModal"></div>
            <div class="relative mx-auto mt-16 w-full max-w-2xl rounded-2xl bg-white dark:bg-[#171513] border border-[#C6A15B]/50 shadow-2xl p-6">
                <h2 id="wedding-modal-title" class="font-serif-luxury text-2xl text-[#171513] dark:text-white mb-4">Create wedding</h2>
                <form wire:submit="saveWedding" class="space-y-4">
                    <div>
                        <label for="wed-name" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Wedding name <span class="text-[#8F7239]">*</span></label>
                        <input id="wed-name" type="text" wire:model="weddingName" maxlength="150" placeholder="Ayesha &amp; Bilal wedding">
                        @error('weddingName') <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="wed-date" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Main wedding date</label>
                            <input id="wed-date" type="date" wire:model="weddingDate" class="input-luxury w-full text-sm">
                        </div>
                        <div>
                            <label for="wed-city" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">City</label>
                            <input id="wed-city" type="text" wire:model="weddingCity" maxlength="80">
                        </div>
                        <div>
                            <label for="wed-venue" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Venue</label>
                            <input id="wed-venue" type="text" wire:model="weddingVenue" maxlength="200">
                        </div>
                        <div>
                            <label for="wed-guests" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Total guests</label>
                            <input id="wed-guests" type="number" min="1" wire:model="weddingGuestCount">
                        </div>
                        <div>
                            <label for="wed-budget" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Total budget (PKR)</label>
                            <input id="wed-budget" type="number" min="0" step="0.01" wire:model="weddingBudget">
                        </div>
                    </div>
                    <div>
                        <label for="wed-notes" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Notes</label>
                        <textarea id="wed-notes" wire:model="weddingNotes" rows="3" class="input-luxury w-full text-sm resize-y"></textarea>
                    </div>
                    <div class="flex items-center justify-end gap-3 pt-2">
                        <button type="button" wire:click="closeWeddingModal" class="btn-outline-gold !h-10 !px-5 text-[11px] font-mono uppercase">Cancel</button>
                        <button type="submit" class="btn-gold !h-10 !px-6 text-[11px] font-mono uppercase">Create Wedding →</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Event modal -->
    @if($showEventModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-modal="true" role="dialog" aria-labelledby="event-modal-title">
            <div class="absolute inset-0 bg-[#171513]/70 backdrop-blur-sm" wire:click="closeEventModal"></div>
            <div class="relative mx-auto mt-16 w-full max-w-2xl rounded-2xl bg-white dark:bg-[#171513] border border-[#C6A15B]/50 shadow-2xl p-6">
                <h2 id="event-modal-title" class="font-serif-luxury text-2xl text-[#171513] dark:text-white mb-4">
                    {{ $isEditingEvent ? 'Edit Event' : 'Create Event' }}
                </h2>

                <form wire:submit="saveEvent" class="space-y-4">
                    <div>
                        <label for="evt-wedding" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Parent wedding / function group</label>
                        <select id="evt-wedding" wire:model="eventWeddingId" class="input-luxury w-full text-sm">
                            <option value="">No parent wedding</option>
                            @foreach($this->weddings as $wedding)
                                <option value="{{ $wedding->id }}">{{ $wedding->name }}</option>
                            @endforeach
                        </select>
                        @error('eventWeddingId') <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="evt-name" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Function name <span class="text-[#8F7239]">*</span></label>
                        <input id="evt-name" type="text" wire:model="eventName" maxlength="150" placeholder="e.g. Ayesha & Bilal — Walima">
                        @error('eventName') <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="evt-type" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Function type</label>
                            <select id="evt-type" wire:model="eventType" class="input-luxury w-full text-sm">
                                @foreach(\App\Models\CustomerEvent::EVENT_TYPES as $type)
                                    <option value="{{ $type }}">{{ ucfirst(strtolower($type)) }}</option>
                                @endforeach
                            </select>
                            @error('eventType') <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="evt-date" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Event date</label>
                            <input id="evt-date" type="date" wire:model="eventDate" class="input-luxury w-full text-sm">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="evt-status" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Status</label>
                            <select id="evt-status" wire:model="eventStatus" class="input-luxury w-full text-sm">
                                @foreach(\App\Models\CustomerEvent::STATUSES as $status)
                                    <option value="{{ $status }}">{{ ucfirst(strtolower(str_replace('_', ' ', $status))) }}</option>
                                @endforeach
                            </select>
                            @error('eventStatus') <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="evt-city" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">City</label>
                            <input id="evt-city" type="text" wire:model="eventCity" maxlength="80" placeholder="Karachi">
                        </div>
                        <div>
                            <label for="evt-venue" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Venue</label>
                            <input id="evt-venue" type="text" wire:model="venueText" maxlength="200" placeholder="Riwaj Grand Banquet">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="evt-guests" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Guests</label>
                            <input id="evt-guests" type="number" min="1" wire:model="guestCount" class="input-luxury w-full text-sm">
                            @error('guestCount') <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="evt-budget" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Estimated budget (PKR)</label>
                            <input id="evt-budget" type="number" step="0.01" min="0" wire:model="estimatedBudget" class="input-luxury w-full text-sm">
                            @error('estimatedBudget') <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label for="evt-notes" class="block text-[10px] font-semibold uppercase tracking-[0.08em] text-stone-600 dark:text-stone-400 mb-1.5">Notes</label>
                        <textarea id="evt-notes" wire:model="eventNotes" rows="3" class="input-luxury w-full text-sm resize-y"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2">
                        <button type="button" wire:click="closeEventModal" class="btn-outline-gold !h-10 !px-5 text-[11px] font-mono uppercase">Cancel</button>
                        <button type="submit" class="btn-gold !h-10 !px-6 text-[11px] font-mono uppercase">
                            {{ $isEditingEvent ? 'Save Changes →' : 'Create Event →' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
