<?php

namespace App\Livewire\Auth;

use App\Livewire\Concerns\VerifiesTurnstile;
use App\Models\Hall;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use App\Models\Venue;
use App\Services\AttributionService;
use App\Services\ReferralService;
use App\Support\Localization;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

/**
 * Generic vendor (business) self-registration.
 *
 * Every tenant is an independent business — venue, photography studio,
 * catering company, car rental, decor house, planner… The business category
 * decides the onboarding path: only SHIFT_VENUE (hall) selections create a
 * Venue + Hall (the legacy flow, preserved); all other categories register
 * a plain business tenant with no venue-specific fields or records.
 */
class Register extends Component
{
    use VerifiesTurnstile;

    public string $hallName = '';

    public string $ownerName = '';

    public string $email = '';

    public string $phone = '';

    public string $city = 'Lahore';

    public int $capacity = 500;

    public float $baseRent = 150000;

    public string $password = '';

    public string $password_confirmation = '';

    public string $referralCode = '';

    /** Selected business category (top-level). Null → legacy venue path. */
    public ?int $vendorCategoryId = null;

    /** Country selected during registration; drives address/currency defaults. */
    public string $country = 'PK';

    /** Country options for the registration form. */
    public array $countries = [];

    /** Active top-level categories offered during registration. */
    public array $categories = [];

    protected $rules = [
        'hallName' => 'required|string|min:3|max:120',
        'ownerName' => 'required|string|min:3|max:100',
        'email' => 'required|email|unique:users,email|unique:tenants,email',
        'phone' => 'required|string|min:10|max:25',
        'city' => 'required|string|max:80',
        'country' => 'required|string|size:2',
        'vendorCategoryId' => 'nullable|integer|exists:vendor_categories,id',
        'password' => 'required|string|min:8|confirmed',
        'referralCode' => 'nullable|string|max:32',
    ];

    public function mount()
    {
        $this->referralCode = mb_strtoupper(trim((string) request()->query('ref', request()->query('referral', ''))));

        $isOpen = Cache::get(
            'platform_vendor_registration_open',
            (bool) config('platform.vendor_registration_open', true)
        );
        if (! $isOpen) {
            session()->flash('error', 'Vendor self-registration is currently paused by platform administrators.');
        }

        $this->categories = VendorCategory::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderBy('sort')
            ->orderBy('name')
            ->get(['id', 'name', 'booking_mode'])
            ->map(fn ($c) => [
                'id' => (int) $c->id,
                'name' => $c->name,
                'booking_mode' => $c->booking_mode,
            ])
            ->values()
            ->toArray();

        if ($this->vendorCategoryId === null) {
            // Legacy default: venue onboarding (also the behaviour when no
            // taxonomy rows exist yet, e.g. unseeded environments).
            $venueCategory = collect($this->categories)->firstWhere('booking_mode', 'SHIFT_VENUE');
            $this->vendorCategoryId = $venueCategory['id'] ?? null;
        }

        $this->countries = collect(Localization::supportedCountries())
            ->mapWithKeys(fn ($code) => [$code => Localization::countryName($code)])
            ->toArray();

        if ($this->country === '' || ! array_key_exists($this->country, $this->countries)) {
            $this->country = (string) config('localization.default_country', 'PK');
        }
    }

    /**
     * Whether the current selection follows the hall/venue onboarding path.
     */
    public function isVenueSelection(): bool
    {
        if ($this->vendorCategoryId === null) {
            return true; // Legacy behaviour: no category selected → venue.
        }

        // The category array is only a presentation aid and can be modified
        // during a Livewire update. Resolve onboarding from current trusted data.
        $bookingMode = VendorCategory::query()
            ->whereKey($this->vendorCategoryId)
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->value('booking_mode');

        // Invalid/removed choices are rejected explicitly by register().
        return $bookingMode === null || $bookingMode === 'SHIFT_VENUE';
    }

    public function register()
    {
        $isOpen = Cache::get(
            'platform_vendor_registration_open',
            (bool) config('platform.vendor_registration_open', true)
        );
        if (! $isOpen) {
            $this->addError('hallName', 'Vendor self-registration is currently paused. Please contact platform concierge.');

            return;
        }

        $throttleKey = 'register|'.request()->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $this->addError('hallName', "Aap dobara se register koshish nahi kar saktay. Baraye meherbani {$seconds} seconds intezar karein. (Too many registration attempts. Please wait {$seconds} seconds.)");

            return;
        }
        RateLimiter::hit($throttleKey, 60);

        $rules = $this->rules;
        $rules['vendorCategoryId'] = [
            'nullable', 'integer',
            Rule::exists('vendor_categories', 'id')->where(fn ($query) => $query
                ->whereNull('parent_id')->where('is_active', true)),
        ];
        $rules['country'] = ['required', 'string', 'size:2', Rule::in(Localization::supportedCountries())];

        // Venue-specific fields are only demanded for venue onboarding —
        // a photographer or caterer never sees or validates hall capacity.
        if ($this->isVenueSelection()) {
            $rules['capacity'] = 'required|integer|min:50|max:5000';
            $rules['baseRent'] = 'required|numeric|min:10000';
        }

        $this->validate($rules);

        if (! $this->verifyTurnstile('vendor_register')) {
            return;
        }

        $isVenue = $this->isVenueSelection();
        $selectedCategoryId = $this->vendorCategoryId;

        $sessionState = request()->hasSession()
            ? (array) request()->session()->get(AttributionService::SESSION_KEY, [])
            : [];
        $sessionReferral = (string) ($sessionState['referral_code'] ?? '');
        $referralCode = trim($this->referralCode ?: $sessionReferral);

        if ($referralCode !== '' && app(AttributionService::class)->normalizeReferralCode($referralCode) === null) {
            $this->addError('referralCode', 'The referral code is invalid.');

            return;
        }

        try {
            $user = $this->registerWithReferral($isVenue, $selectedCategoryId, $referralCode);
        } catch (RoleDoesNotExist) {
            Log::error('Vendor registration unavailable: required role is missing.');
            $this->addError('email', 'Registration is temporarily unavailable. Please try again later.');

            return;
        } catch (\InvalidArgumentException $exception) {
            $this->addError('referralCode', $exception->getMessage());

            return;
        }

        Auth::login($user);
        session()->regenerate();

        if (! $isVenue) {
            session()->flash(
                'message',
                'Congratulations! Your business has been registered and is now under platform review. '
                .'Complete your profile, services and portfolio, then request a marketplace listing after verification. Publication requires admin approval.'
            );

            return redirect()->route($this->postRegistrationRoute());
        }

        session()->flash(
            'message',
            'Congratulations! Your hall has been registered and is now under platform review. '
            .'Complete your venue details; photos are optional. To appear in marketplace browsing, give permission in Listing Settings. Marketplace publication requires administrator approval.'
        );

        return redirect()->route('hall.media');
    }

    /** @param array<mixed>|int|null $selectedCategoryId */
    private function registerWithReferral(bool $isVenue, mixed $selectedCategoryId, string $referralCode): User
    {
        return DB::transaction(function () use ($isVenue, $selectedCategoryId, $referralCode): User {
            // 1. Create Tenant (an independent business)
            $slug = Str::slug($this->hallName).'-'.Str::lower(Str::random(5));
            $defaultPlan = SubscriptionPlan::where('slug', 'starter-marquee')->first()
                ?? SubscriptionPlan::where('is_active', true)->orderBy('price_monthly', 'asc')->first();

            // Trial length: the plan's configured trial when set, otherwise the
            // platform complimentary window. Both are configuration, never
            // hardcoded pricing.
            $trialDays = (int) ($defaultPlan?->trial_days ?? 0);
            if ($trialDays <= 0) {
                $trialDays = (int) config('platform.free_access_days', 30);
            }
            $trialEndsAt = now()->addDays($trialDays);

            $tenant = Tenant::create([
                'name' => $this->hallName,
                'slug' => $slug,
                'email' => $this->email,
                'phone' => $this->phone,
                'address' => $this->city.($this->country !== '' ? ', '.Localization::countryName($this->country) : ''),
                'city' => $this->city,
                'country' => $this->country,
                'vendor_category_id' => $selectedCategoryId,
                'subscription_plan' => $defaultPlan?->name ?? 'Starter Marquee',
                'subscription_plan_id' => $defaultPlan?->id,
                'subscription_status' => 'TRIAL',
                'billing_cycle' => 'MONTHLY',
                'subscription_starts_at' => now(),
                'subscription_expires_at' => $trialEndsAt,
                'trial_ends_at' => $trialEndsAt,
                'verification_status' => 'PENDING',
                'currency' => Localization::currency(null),
                'is_active' => true,
            ]);

            if ($isVenue) {
                // 2a. Create Venue (venue businesses only — legacy flow)
                $venue = Venue::create([
                    'tenant_id' => $tenant->id,
                    'name' => $this->hallName.' Complex',
                    'slug' => Str::slug($this->hallName.'-complex'),
                    'city' => $this->city,
                    'address' => $this->city.($this->country !== '' ? ', '.Localization::countryName($this->country) : ''),
                    'phone' => $this->phone,
                    'email' => $this->email,
                    'is_active' => true,
                ]);

                // 2b. Create Hall
                Hall::create([
                    'tenant_id' => $tenant->id,
                    'venue_id' => $venue->id,
                    'name' => $this->hallName,
                    'min_capacity' => (int) ($this->capacity * 0.4),
                    'max_capacity' => $this->capacity,
                    'base_rent' => $this->baseRent,
                    'description' => null,
                    'cover_image' => null,
                    'images' => [],
                    'videos' => [],
                    'is_active' => true,
                ]);
            }

            // 3. Create User
            $owner = User::create([
                'tenant_id' => $tenant->id,
                'name' => $this->ownerName,
                'email' => $this->email,
                'phone' => $this->phone,
                'role' => 'ROLE_TENANT_OWNER',
                'password' => Hash::make($this->password),
            ]);

            if (method_exists($owner, 'assignRole')) {
                $owner->assignRole('ROLE_TENANT_OWNER');
            }

            if ($referralCode !== '') {
                app(ReferralService::class)->attributeRegistration($owner, $referralCode, 'VENDOR_REGISTRATION', $tenant);
            }

            app(AttributionService::class)->recordLead('VENDOR_REGISTRATION', (string) $owner->id, [
                'user_id' => $owner->id,
                'tenant_id' => $tenant->id,
                'converted_at' => now(),
            ]);

            return $owner;
        });
    }

    /**
     * Category-aware landing dashboard for non-venue businesses.
     */
    private function postRegistrationRoute(): string
    {
        $map = [
            'photography' => 'vendor.dashboard.photography',
            'catering' => 'vendor.dashboard.catering',
            'decoration' => 'vendor.dashboard.decoration',
            'beauty-bridal' => 'vendor.dashboard.beauty-bridal',
            'wedding-planners' => 'vendor.dashboard.wedding-planners',
        ];

        if ($this->vendorCategoryId !== null) {
            $slug = VendorCategory::query()
                ->where('id', $this->vendorCategoryId)
                ->value('slug');

            if (is_string($slug) && isset($map[$slug])) {
                return $map[$slug];
            }
        }

        return 'vendor.dashboard.generic';
    }

    public function render()
    {
        $defaultPlan = SubscriptionPlan::where('slug', 'starter-marquee')->first()
            ?? SubscriptionPlan::where('is_active', true)->orderBy('price_monthly', 'asc')->first();

        $trialDays = (int) ($defaultPlan?->trial_days ?? 0);
        if ($trialDays <= 0) {
            $trialDays = (int) config('platform.free_access_days', 30);
        }

        return view('livewire.auth.register', [
            'trialDays' => $trialDays,
            'defaultPlan' => $defaultPlan,
            'billingEnabled' => (bool) config('platform.billing_enabled', false),
        ])->layout('components.layouts.auth', ['title' => 'Register Your Business - Riwaj Grand']);
    }
}
