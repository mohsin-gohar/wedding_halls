<div class="py-12 bg-[#F8F5EF] dark:bg-[#171513] text-[#171513] dark:text-[#F8F5EF] transition-colors">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-14">

        <!-- Page Header -->
        <div class="border-b border-[#E7E5E4] dark:border-white/10 pb-8 space-y-3">
            <div class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#8F7239] dark:text-[#C6A15B]">
                <span>Concierge &amp; Direct Support</span>
                <span>•</span>
                <span>Immediate Assistance</span>
            </div>
            <h1 class="font-serif-luxury text-4xl sm:text-5xl text-[#171513] dark:text-white font-normal">
                Contact Riwaj Grand
            </h1>
            <p class="text-stone-600 dark:text-stone-300 text-sm max-w-2xl font-normal leading-relaxed">
                Whether you are planning a high-profile wedding celebration or require enterprise hall management SaaS solutions, our dedicated team is at your service.
            </p>
        </div>

        <!-- Contact Form & Direct Details Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-start">
            
            <!-- Left: Contact Form (7 cols) -->
            <div class="lg:col-span-7 bg-white dark:bg-[#1a1714] border border-[#E7E5E4] dark:border-[#C6A15B]/30 rounded-2xl p-8 sm:p-10 shadow-sm space-y-6">
                <div>
                    <span class="text-[11px] uppercase font-semibold tracking-[0.16em] text-[#8F7239] dark:text-[#C6A15B] block font-sans">Direct Inquiry Form</span>
                    <h2 class="font-serif-luxury text-2xl sm:text-3xl text-[#171513] dark:text-white font-normal mt-1">Send an Official Message</h2>
                </div>

                @if($isSubmitted)
                    <div role="status" class="p-6 rounded-xl bg-[#C6A15B]/15 dark:bg-[#171513]/85 border border-[#C6A15B]/60 dark:border-[#C6A15B]/50 text-[#8F7239] dark:text-[#E8DCBE] space-y-2">
                        <strong class="font-cinzel text-lg block">✓ Inquiry received</strong>
                        <p class="text-xs leading-relaxed">
                            Thank you, {{ $name }}. We’ve received your wedding inquiry. If we need more details, we can use the contact information you provided.
                        </p>
                    </div>
                @else
                    <form wire:submit="submitInquiry" class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="contact-name" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">Your Full Name *</label>
                                <input type="text" id="contact-name" wire:model="name" required class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm rounded-lg">
                                @error('name') <span class="text-xs text-rose-600 dark:text-rose-400 font-sans">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="contact-email" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">Email Address *</label>
                                <input type="email" id="contact-email" wire:model="email" required class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm rounded-lg">
                                @error('email') <span class="text-xs text-rose-600 dark:text-rose-400 font-sans">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label for="contact-phone" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">Phone / WhatsApp *</label>
                                <input type="tel" id="contact-phone" wire:model="phone" required placeholder="+92 300 1234567" class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm rounded-lg">
                                @error('phone') <span class="text-xs text-rose-600 dark:text-rose-400 font-sans">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="contact-city" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">City</label>
                                <select id="contact-city" wire:model="city" required class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm rounded-lg">
                                    <option value="Lahore">Lahore</option>
                                    <option value="Islamabad">Islamabad</option>
                                    <option value="Karachi">Karachi</option>
                                    <option value="Rawalpindi">Rawalpindi</option>
                                    <option value="Faisalabad">Faisalabad</option>
                                </select>
                            </div>
                            <div>
                                <label for="contact-eventDate" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">Tentative Event Date</label>
                                <input type="date" id="contact-eventDate" wire:model="eventDate" class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm rounded-lg">
                            </div>
                        </div>

                        <div>
                            <label for="contact-message" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">Event Details &amp; Requirements *</label>
                            <textarea id="contact-message" wire:model="message" required rows="4" placeholder="Mention guest count, preferred halls, catering preferences, or hall owner inquiry..." class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm rounded-lg"></textarea>
                            @error('message') <span class="text-xs text-rose-600 dark:text-rose-400 font-sans">{{ $message }}</span> @enderror
                        </div>

                        @include('components.turnstile', ['action' => 'contact'])

                        <button type="submit" class="btn-gold !w-full !h-11 text-xs font-bold font-sans tracking-wide rounded-xl shadow-sm">
                            Transmit Inquiry &rarr;
                        </button>
                    </form>
                @endif
            </div>

            <!-- Right: Direct Concierge & Office Locations (5 cols) -->
            <div class="lg:col-span-5 space-y-6">
                <!-- Direct Concierge Chatbot Box -->
                <div class="bg-[#171513] text-white p-8 rounded-2xl border border-[#C6A15B]/35 shadow-md space-y-4">
                    <span class="text-[11px] uppercase font-semibold tracking-[0.16em] text-[#C6A15B] block font-sans">Automated platform guide</span>
                    <h3 class="font-serif-luxury text-2xl font-normal text-white">Live Concierge Chatbot</h3>
                    <p class="text-xs text-stone-300 font-light leading-relaxed">
                        Ask about venue discovery, shift timings and platform registration. For personal assistance, use the inquiry form.
                    </p>
                    <a href="{{ route('public.concierge') }}" 
                       class="btn-gold !w-full !h-11 text-xs font-bold font-sans tracking-wide flex items-center justify-center gap-2 rounded-xl shadow-sm">
                        <span>Launch platform chatbot &rarr;</span>
                    </a>
                </div>

                <!-- Office Locations -->
                <div class="bg-white dark:bg-[#1a1714] border border-[#E7E5E4] dark:border-white/10 rounded-2xl p-6 space-y-4 shadow-sm">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-stone-800 dark:text-white border-b border-[#E7E5E4] dark:border-white/10 pb-2.5 font-sans">
                        Regional Offices in Pakistan
                    </h4>

                    <div class="space-y-4 text-xs text-stone-600 dark:text-stone-300">
                        <div>
                            <strong class="text-stone-900 dark:text-[#C6A15B] block font-semibold">Lahore Flagship (Headquarters):</strong>
                            <span>Plot 42, Main Boulevard, Gulberg III, Lahore, Punjab</span>
                            <span class="block text-stone-500 dark:text-stone-400 text-[11px] font-sans mt-0.5">Phone: +92 42 35789000</span>
                        </div>

                        <div>
                            <strong class="text-stone-900 dark:text-[#C6A15B] block font-semibold">Islamabad Regional Office:</strong>
                            <span>Office 402, Beverly Centre, Blue Area, Islamabad</span>
                            <span class="block text-stone-500 dark:text-stone-400 text-[11px] font-sans mt-0.5">Phone: +92 51 2800112</span>
                        </div>

                        <div>
                            <strong class="text-stone-900 dark:text-[#C6A15B] block font-semibold">Karachi Corporate Desk:</strong>
                            <span>Executive Tower, Clifton Block 4, Karachi, Sindh</span>
                            <span class="block text-stone-500 dark:text-stone-400 text-[11px] font-sans mt-0.5">Phone: +92 21 35899000</span>
                        </div>
                    </div>
                </div>
            </div>

        </div>

    </div>
</div>
