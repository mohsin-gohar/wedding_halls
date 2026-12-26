<div class="w-full max-w-2xl mx-auto">
    <!-- Card Container -->
    <div class="bg-white dark:bg-[#171513] border border-[#E7E5E4] dark:border-white/10 rounded-2xl p-7 sm:p-10 shadow-xl space-y-6 relative overflow-hidden">

        <!-- Brand Logo -->
        <div class="flex justify-center -mb-1">
            <img src="{{ asset('images/riwaj-grand-mark.png') }}" width="56" height="56" fetchpriority="high" decoding="async" alt="Riwaj Grand Logo" class="h-14 w-14 object-contain rounded-xl border border-[#C6A15B]/40 bg-[#171513] shadow-sm p-1">
        </div>

        <!-- Heading Section (Clean, Universal Luxury) -->
        <div class="text-center space-y-1.5">
            <h1 class="font-serif-luxury text-2xl sm:text-3xl text-[#171513] dark:text-white font-normal tracking-tight">
                Register Your Business
            </h1>
            <p class="text-xs text-stone-500 dark:text-stone-400 font-sans max-w-md mx-auto leading-relaxed">
                Halls, photographers, caterers, decor, transport, planners &mdash; list your event business and manage it on Pakistan's premier event network.
            </p>
            <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-[#C6A15B]/10 border border-[#C6A15B]/40 text-[#8F7239] dark:text-[#C6A15B] text-[10px] font-sans font-bold uppercase tracking-wider">
                <span class="w-1.5 h-1.5 rounded-full bg-[#C6A15B]"></span>
                100% Free Launch Registration
            </div>
            <p class="mt-2 text-[11px] text-stone-500 dark:text-stone-400 font-sans leading-relaxed">
                Your <strong>{{ $trialDays }}-day</strong> complimentary access starts when you register. Marketplace approval does not reset this period.
                @if($billingEnabled && $defaultPlan && (float) $defaultPlan->price_monthly > 0)
                    If you choose a paid plan after the trial, it is available at its published price (PKR {{ number_format((float) $defaultPlan->price_monthly) }}/month, or weekly/yearly equivalents shown in the subscription portal). Payment is <strong>CASH only</strong>, verified by platform finance. No auto-charge.
                @else
                    Paid plans are disabled during the free launch. There is no charge, but access can end after the complimentary period and any applicable grace period.
                @endif
            </p>
        </div>

        <!-- Flash Messages -->
        @if(session('message'))
            <div class="p-3 rounded-lg bg-[#C6A15B]/15 border border-[#C6A15B]/50 text-[#8F7239] dark:text-[#C6A15B] text-xs text-center font-medium">
                {{ session('message') }}
            </div>
        @endif

        @if(session('error'))
            <div class="p-3 rounded-lg bg-red-950/40 border border-red-700/60 text-red-300 text-xs text-center font-medium">
                {{ session('error') }}
            </div>
        @endif

        <!-- Registration Form -->
        <form wire:submit="register" class="space-y-6">
            
            <!-- Business Details -->
            <div class="space-y-3.5 pb-2 border-b border-[#E7E5E4] dark:border-white/10">
                <div class="text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 font-sans flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#C6A15B]"></span>
                    <span>Business Information</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    @if(count($categories) > 0)
                        <div class="sm:col-span-2">
                            <label for="business-category" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                                Business Category *
                            </label>
                            <select id="business-category"
                                    name="vendorCategoryId"
                                    wire:model.live="vendorCategoryId"
                                    required
                                    class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm w-full">
                                @foreach($categories as $category)
                                    <option value="{{ $category['id'] }}">{{ $category['name'] }}</option>
                                @endforeach
                            </select>
                            <span class="text-[11px] text-stone-400 dark:text-stone-500 mt-1 block font-sans">Choose what your business actually does — hall fields only appear for venue categories.</span>
                            @error('vendorCategoryId') <span class="text-rose-500 text-xs mt-1 block font-sans">{{ $message }}</span> @enderror
                        </div>
                    @endif

                    <div class="sm:col-span-2">
                        <label for="hall-name" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                            Business / Brand Name *
                        </label>
                        <input id="hall-name" 
                               name="hallName" 
                               type="text" 
                               wire:model="hallName" 
                               required 
                               autofocus
                               placeholder="e.g. The Royal Crystal Ballroom / Lens & Lantern Studio"
                               class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm w-full">
                        @error('hallName') <span class="text-rose-500 text-xs mt-1 block font-sans">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label for="city" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                            City / Location *
                        </label>
                        <input id="city" 
                               name="city" 
                               type="text" 
                               wire:model="city" 
                               required 
                               placeholder="Lahore, Islamabad, Karachi..."
                               class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm w-full">
                        @error('city') <span class="text-rose-500 text-xs mt-1 block font-sans">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label for="country" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                            Country *
                        </label>
                        <select id="country" 
                                name="country" 
                                wire:model.live="country" 
                                required 
                                class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm w-full">
                            @foreach($countries as $code => $name)
                                <option value="{{ $code }}" {{ $country === $code ? 'selected' : '' }}>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('country') <span class="text-rose-500 text-xs mt-1 block font-sans">{{ $message }}</span> @enderror
                    </div>

                    @if($this->isVenueSelection())
                        <div>
                            <label for="capacity" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                                Max Guest Capacity *
                            </label>
                            <input id="capacity" 
                                   name="capacity" 
                                   type="number" 
                                   wire:model="capacity" 
                                   required 
                                   min="50" 
                                   max="5000" 
                                   placeholder="500"
                                   class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm w-full">
                            @error('capacity') <span class="text-rose-500 text-xs mt-1 block font-sans">{{ $message }}</span> @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label for="base-rent" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                                Standard Base Shift Rental (PKR) *
                            </label>
                            <input id="base-rent" 
                                   name="baseRent" 
                                   type="number" 
                                   wire:model="baseRent" 
                                   required 
                                   min="10000" 
                                   step="5000" 
                                   placeholder="150000"
                                   class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm font-semibold w-full">
                            <span class="text-[11px] text-stone-400 dark:text-stone-500 mt-1 block font-sans">Starting shift rental fee (Afternoon or Evening)</span>
                            @error('baseRent') <span class="text-rose-500 text-xs mt-1 block font-sans">{{ $message }}</span> @enderror
                        </div>
                    @endif
                </div>
            </div>

            <!-- Owner & Account Details -->
            <div class="space-y-3.5">
                <div class="text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 font-sans flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#C6A15B]"></span>
                    <span>Account &amp; Management</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="owner-name" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                            Owner / Director Name *
                        </label>
                        <input id="owner-name" 
                               name="ownerName" 
                               type="text" 
                               wire:model="ownerName" 
                               required 
                               autocomplete="name" 
                               placeholder="Sheikh Ahsan Tariq"
                               class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm w-full">
                        @error('ownerName') <span class="text-rose-500 text-xs mt-1 block font-sans">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label for="owner-phone" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                            Official Mobile / WhatsApp *
                        </label>
                        <input id="owner-phone" 
                               name="phone" 
                               type="tel" 
                               wire:model="phone" 
                               required 
                               autocomplete="tel" 
                               placeholder="+92 300 1234567"
                               class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm w-full">
                        @error('phone') <span class="text-rose-500 text-xs mt-1 block font-sans">{{ $message }}</span> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="owner-email" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                            Official Business Email *
                        </label>
                        <input id="owner-email" 
                               name="email" 
                               type="email" 
                               wire:model="email" 
                               required 
                               autocomplete="email" 
                               placeholder="management@royalballroom.pk"
                               class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm w-full">
                        @error('email') <span class="text-rose-500 text-xs mt-1 block font-sans">{{ $message }}</span> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <label for="vendor-referral" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                            Referral Code (optional)
                        </label>
                        <input id="vendor-referral" name="referralCode" type="text" wire:model="referralCode" maxlength="32" autocomplete="off" placeholder="RG-XXXXXXXX" class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm w-full">
                        @error('referralCode') <span class="text-rose-500 text-xs mt-1 block font-sans">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label for="owner-password" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                            Portal Password *
                        </label>
                        <input id="owner-password" 
                               name="password" 
                               type="password" 
                               wire:model="password" 
                               required 
                               autocomplete="new-password" 
                               placeholder="••••••••"
                               class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm w-full">
                        @error('password') <span class="text-rose-500 text-xs mt-1 block font-sans">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label for="owner-password-confirm" class="block text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300 mb-1.5 font-sans">
                            Confirm Password *
                        </label>
                        <input id="owner-password-confirm" 
                               name="password_confirmation" 
                               type="password" 
                               wire:model="password_confirmation" 
                               required 
                               autocomplete="new-password" 
                               placeholder="••••••••"
                               class="input-luxury dark:bg-[#171513] dark:text-white dark:border-white/20 text-sm w-full">
                    </div>
                </div>
            </div>

            <!-- Free Launch & Admin Approval Notice -->
            <div class="p-3.5 rounded-xl bg-[#F8F5EF] dark:bg-white/5 border border-[#C6A15B]/40 text-stone-700 dark:text-stone-300 text-xs space-y-1">
                <div class="flex items-center gap-1.5 font-bold text-[#8F7239] dark:text-[#C6A15B] uppercase text-[10px] font-mono">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ $this->isVenueSelection() ? 'Venue review and publication' : 'Vendor listing approval' }}</span>
                </div>
                <p class="leading-relaxed">
                    @if($this->isVenueSelection())
                        Our team reviews your venue before it appears in the public venue directory.
                    @else
                        After verification, the business owner can request a marketplace listing. It appears only after admin approval, and the owner can hide it at any time.
                    @endif
                </p>
            </div>

            <!-- Submit Button -->
            <div class="pt-2">
                @include('components.turnstile', ['action' => 'vendor_register'])
                <button type="submit" 
                        wire:loading.attr="disabled" wire:target="register"
                        class="btn-gold !w-full !h-11 text-xs font-bold uppercase tracking-wider font-sans rounded-lg shadow-sm transition-all duration-200 flex items-center justify-center gap-2 cursor-pointer">
                    <span wire:loading.remove wire:target="register">{{ $this->isVenueSelection() ? 'Register Venue' : 'Register Business' }} &rarr;</span>
                    <span wire:loading wire:target="register" class="inline-flex items-center gap-2">
                        <svg class="animate-spin h-4 w-4 text-[#171513]" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        <span>{{ $this->isVenueSelection() ? 'Creating Venue Account...' : 'Creating Business Account...' }}</span>
                    </span>
                </button>
            </div>
        </form>

        <!-- Clean Footer Link -->
        <div class="pt-4 border-t border-[#E7E5E4] dark:border-white/10 text-center text-xs text-stone-500 dark:text-stone-400 space-y-2">
            <div>
                <span>Already have an account?</span>
                <a href="{{ route('login') }}" class="text-[#8F7239] dark:text-[#C6A15B] hover:underline font-semibold ml-1">
                    Sign in &rarr;
                </a>
            </div>
            <div class="text-[11px] pt-1">
                <span>Looking to book a wedding hall as a guest?</span>
                <a href="{{ route('customer.register') }}" class="text-stone-500 dark:text-stone-400 hover:text-[#8F7239] dark:hover:text-[#C6A15B] underline ml-1">
                    Create guest account &rarr;
                </a>
            </div>
        </div>

    </div>
</div>
