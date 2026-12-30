<?php

use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\HallChatVoiceController;
use App\Http\Controllers\ListingInquiryInboxController;
use App\Http\Controllers\PrintProofDownloadController;
use App\Http\Controllers\PublicAgentController;
use App\Http\Controllers\PublicLegalDocumentController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\VendorRecruitmentDocumentController;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Http\Middleware\RequirePortalPermission;
use App\Livewire\AdminCategoryManager;
use App\Livewire\AdminDashboard;
use App\Livewire\AttendanceCalendar;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Auth\TwoFactorAuthComponent;
use App\Livewire\Auth\VerifyEmail;
use App\Livewire\BeautyBridalDashboard;
use App\Livewire\CalendarShiftGrid;
use App\Livewire\CatererDashboard;
use App\Livewire\CommissionCollections;
use App\Livewire\CustomDomainAdmin;
use App\Livewire\CustomDomainManager;
use App\Livewire\CustomerDashboard;
use App\Livewire\CustomerEventWorkspace;
use App\Livewire\CustomerFavorites;
use App\Livewire\CustomerLogin;
use App\Livewire\CustomerRegister;
use App\Livewire\Dashboard;
use App\Livewire\DecoratorDashboard;
use App\Livewire\DirectBooking;
use App\Livewire\ExpenseTracker;
use App\Livewire\FloorPlanDesigner;
use App\Livewire\HallChat;
use App\Livewire\HallMediaManager;
use App\Livewire\HelpCenter;
use App\Livewire\InventoryTracker;
use App\Livewire\KitchenKotBoard;
use App\Livewire\MeasurementTemplates;
use App\Livewire\MultiVendorRfq;
use App\Livewire\NotificationCenter;
use App\Livewire\PackageManager;
use App\Livewire\PhotographerDashboard;
use App\Livewire\PublicAbout;
use App\Livewire\PublicAvailabilityChecker;
use App\Livewire\PublicContact;
use App\Livewire\PublicFaqs;
use App\Livewire\PublicGallery;
use App\Livewire\PublicGuestRsvp;
use App\Livewire\PublicHallDetails;
use App\Livewire\PublicMarketplace;
use App\Livewire\PublicMenus;
use App\Livewire\PublicPolicies;
use App\Livewire\PublicServices;
use App\Livewire\PublicVendorCityCategory;
use App\Livewire\PublicVendorProfile;
use App\Livewire\PublicVendors;
use App\Livewire\PublicVenues;
use App\Livewire\ReferralAdmin;
use App\Livewire\ReferralCenter;
use App\Livewire\StaffAttendance;
use App\Livewire\StaffManager;
use App\Livewire\StaffPayroll;
use App\Livewire\SubscriptionPortal;
use App\Livewire\SupportCenter;
use App\Livewire\UtilityFuelTracker;
use App\Livewire\VendorAvailabilityManager;
use App\Livewire\VendorBookingsBoard;
use App\Livewire\VendorCategoryOperations;
use App\Livewire\VendorCompare;
use App\Livewire\VendorFinanceBoard;
use App\Livewire\VendorFleetRoster;
use App\Livewire\VendorGarmentCatalog;
use App\Livewire\VendorLocationsManager;
use App\Livewire\VendorMarketplaceListing;
use App\Livewire\VendorPortfolioManager;
use App\Livewire\VendorQuoteRequest;
use App\Livewire\VendorQuotesBoard;
use App\Livewire\VendorRecruitment;
use App\Livewire\VendorRecruitmentAdmin;
use App\Livewire\VendorRoomInventory;
use App\Livewire\VendorServicesManager;
use App\Livewire\WeddingPlannerDashboard;
use App\Livewire\WhatsAppRsvpManager;
use App\Livewire\WhiteLabelSite;
use App\Models\AuditLog;
use App\Models\Hall;
use App\Models\Package;
use App\Models\ServicePayment;
use App\Models\Tenant;
use App\Models\VendorCategory;
use App\Models\VendorPayout;
use App\Services\ServiceBookingService;
use App\Support\CashOnlyPayments;
use App\Support\PermissionMatrix;
use App\Support\PortalLogin;
use App\Support\PublicSitemapMetadata;
use App\Support\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
|--------------------------------------------------------------------------
| 1. Public Marketplace & Guest Experience Routes
|--------------------------------------------------------------------------
*/
// Cinematic Homepage (Cached with automatic fallback). Serve a Markdown
// representation only when the client explicitly prefers text/markdown.
Route::get('/', function (Request $request) {
    if (PublicAgentController::prefersMarkdown($request)) {
        return app(PublicAgentController::class)->homepageMarkdown();
    }

    [$halls, $packages] = Cache::remember('home.featured.v3', 120, function () {
        $featuredHalls = Hall::with(['venue', 'tenant'])
            ->publicVisible()
            ->whereHas('tenant', fn ($q) => $q->where('tenants.marketplace_visible', true))
            ->take(6)
            ->get();

        $featuredPackages = Package::where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('tenant_id')
                    ->orWhereHas('tenant', function ($q) {
                        $q->marketplaceVisible();
                    });
            })
            ->take(4)
            ->get();

        return [$featuredHalls, $featuredPackages];
    });

    $response = response()->view('welcome', compact('halls', 'packages'));
    $response->headers->set('Link', app(PublicAgentController::class)->linkHeader());
    $response->headers->set('Vary', 'Accept');

    return $response;
})->middleware('throttle:public-pages')->name('home');

// Dynamic robots.txt so the sitemap URL follows APP_URL/config instead of a
// hardcoded production hostname.
Route::get('/robots.txt', function () {
    $lines = [
        'User-agent: *',
        'Content-Signal: search=yes, ai-train=no',
        'Allow: /',
        'Disallow: /admin',
        'Disallow: /dashboard',
        'Disallow: /vendor/dashboard',
        'Disallow: /vendor/bookings',
        'Disallow: /vendor/quotes',
        'Disallow: /vendor/services',
        'Disallow: /vendor/finance',
        'Disallow: /vendor/portfolio',
        'Disallow: /vendor/locations',
        'Disallow: /vendor/team',
        'Disallow: /vendor/settings',
        'Disallow: /customer/dashboard',
        'Disallow: /documents/',
        'Disallow: /.riwaj-redeploy-inbox/',
        '',
        'Sitemap: '.PublicSitemapMetadata::url('sitemap'),
    ];

    return response(implode("\n", $lines), 200, [
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->middleware('throttle:public-pages')->name('robots');

// Dynamic XML Sitemap for Search Engines
Route::get('/sitemap.xml', function () {
    $staticPages = [
        'home' => ['resources/views/welcome.blade.php'],
        'public.venues' => ['resources/views/livewire/public-venues.blade.php', 'app/Livewire/PublicVenues.php'],
        'marketplace' => ['resources/views/livewire/public-marketplace.blade.php', 'app/Livewire/PublicMarketplace.php'],
        'public.vendors' => ['resources/views/livewire/public-vendors.blade.php', 'app/Livewire/PublicVendors.php'],
        'public.gallery' => ['resources/views/livewire/public-gallery.blade.php', 'app/Livewire/PublicGallery.php'],
        'public.packages' => ['resources/views/livewire/public-menus.blade.php', 'app/Livewire/PublicMenus.php'],
        'public.menus' => ['resources/views/livewire/public-menus.blade.php', 'app/Livewire/PublicMenus.php'],
        'public.services' => ['resources/views/livewire/public-services.blade.php', 'app/Livewire/PublicServices.php'],
        'public.about' => ['resources/views/livewire/public-about.blade.php', 'app/Livewire/PublicAbout.php'],
        'public.contact' => ['resources/views/livewire/public-contact.blade.php', 'app/Livewire/PublicContact.php'],
        'public.faqs' => ['resources/views/livewire/public-faqs.blade.php', 'app/Livewire/PublicFaqs.php'],
        'public.availability' => ['resources/views/livewire/public-availability-checker.blade.php', 'app/Livewire/PublicAvailabilityChecker.php'],
    ];
    foreach (['terms', 'privacy', 'cancellation'] as $policy) {
        $staticPages['public.policies.'.$policy] = ['resources/views/livewire/public-policies.blade.php', 'app/Livewire/PublicPolicies.php'];
    }
    foreach (['vendor-agreement', 'commission-policy', 'subscription-terms', 'customer-booking-terms'] as $policy) {
        $staticPages['public.policies.'.$policy] = ['resources/views/policies/legal-document.blade.php', 'app/Http/Controllers/PublicLegalDocumentController.php'];
    }

    // Only public, eligible data is used to estimate content changes.
    // Private bookings, messages, customers and ERP records are never queried.
    $halls = Hall::publicVisible()
        ->whereHas('tenant', fn ($q) => $q->where('tenants.marketplace_visible', true))
        ->whereNotNull('slug')
        ->get(['slug', 'updated_at', 'created_at']);

    $categories = VendorCategory::query()->active()->get(['id', 'parent_id', 'slug', 'updated_at', 'created_at']);
    $vendors = Tenant::query()->marketplaceVisible()->whereNotNull('slug')
        ->get(['slug', 'city', 'vendor_category_id', 'updated_at', 'created_at']);
    $packageDate = Package::query()->where('is_active', true)
        ->where(fn ($query) => $query->whereNull('tenant_id')->orWhereHas('tenant', fn ($q) => $q->marketplaceVisible()))
        ->max('updated_at');
    $recordDates = static fn ($records) => $records->map(fn ($record) => $record->updated_at ?? $record->created_at);
    $hallDates = $recordDates($halls);
    $vendorDates = $recordDates($vendors);
    $categoryDates = $recordDates($categories);

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

    foreach ($staticPages as $name => $files) {
        $dates = match ($name) {
            'home' => $hallDates->concat([$packageDate]),
            'public.venues', 'marketplace', 'public.gallery', 'public.availability' => $hallDates,
            'public.vendors' => $vendorDates->concat($categoryDates),
            'public.packages', 'public.menus' => [$packageDate],
            default => [],
        };
        $xml .= PublicSitemapMetadata::entry(
            PublicSitemapMetadata::url($name),
            PublicSitemapMetadata::lastModified($files, $dates),
            'daily',
            '0.8',
        );
    }

    foreach ($categories->whereNull('parent_id') as $category) {
        $categoryIds = $categories->where('parent_id', $category->id)->pluck('id')->push($category->id);
        $dates = $recordDates($vendors->whereIn('vendor_category_id', $categoryIds))
            ->concat($recordDates($categories->whereIn('id', $categoryIds)));
        $xml .= PublicSitemapMetadata::entry(
            PublicSitemapMetadata::url('public.vendors', ['category' => $category->slug]),
            PublicSitemapMetadata::lastModified($staticPages['public.vendors'], $dates),
            'weekly',
            '0.7',
        );
    }

    foreach ($halls as $hall) {
        $xml .= PublicSitemapMetadata::entry(
            PublicSitemapMetadata::url('hall.showcase', ['slug' => $hall->slug]),
            PublicSitemapMetadata::lastModified(['app/Livewire/PublicHallDetails.php', 'resources/views/livewire/public-hall-details.blade.php'], [$hall->updated_at ?? $hall->created_at]),
            'weekly',
            '0.9',
        );
    }

    foreach ($vendors as $vendor) {
        $xml .= PublicSitemapMetadata::entry(
            PublicSitemapMetadata::url('public.vendor-profile', ['slug' => $vendor->slug]),
            PublicSitemapMetadata::lastModified(['app/Livewire/PublicVendorProfile.php', 'resources/views/livewire/public-vendor-profile.blade.php'], [$vendor->updated_at ?? $vendor->created_at]),
            'weekly',
            '0.8',
        );
    }

    // Real city and city/category combinations only. Each lastmod tracks
    // records visible on that page rather than the time of the XML request.
    $vendorCities = $vendors->filter(fn ($vendor) => filled($vendor->city))
        ->groupBy(fn ($vendor) => Str::slug((string) $vendor->city));
    $activeCategories = $categories->keyBy('id');
    $cityFiles = ['app/Livewire/PublicVendorCityCategory.php', 'resources/views/livewire/public-vendor-city-category.blade.php'];

    foreach ($vendorCities as $citySlug => $tenants) {
        if ($citySlug === '') {
            continue;
        }
        $xml .= PublicSitemapMetadata::entry(
            PublicSitemapMetadata::url('public.vendors.city', ['city' => $citySlug]),
            PublicSitemapMetadata::lastModified($cityFiles, $recordDates($tenants)),
            'weekly',
            '0.7',
        );

        foreach ($tenants->groupBy('vendor_category_id') as $categoryId => $matching) {
            $category = $activeCategories->get($categoryId);
            if (! $category || empty($category->slug)) {
                continue;
            }
            $categoryIds = $categories->where('parent_id', $category->id)->pluck('id')->push($category->id);
            $dates = $recordDates($tenants->whereIn('vendor_category_id', $categoryIds))
                ->concat($recordDates($categories->whereIn('id', $categoryIds)));
            $xml .= PublicSitemapMetadata::entry(
                PublicSitemapMetadata::url('public.vendors.city-category', ['city' => $citySlug, 'category' => $category->slug]),
                PublicSitemapMetadata::lastModified($cityFiles, $dates),
                'weekly',
                '0.7',
            );
        }
    }

    $xml .= '</urlset>';

    return response($xml, 200, [
        'Content-Type' => 'application/xml; charset=UTF-8',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->middleware('throttle:public-pages')->name('sitemap');

// Public agent discovery resources. All MCP tools are read-only and scoped to
// publicly visible marketplace listings; private portal routes are excluded.
Route::get('/llms.txt', [PublicAgentController::class, 'llms'])
    ->middleware('throttle:public-pages')
    ->name('agent.llms');
Route::get('/index.md', [PublicAgentController::class, 'homepageMarkdown'])
    ->middleware('throttle:public-pages')
    ->name('agent.home-markdown');
Route::get('/.well-known/mcp/server-card.json', [PublicAgentController::class, 'legacyServerCard'])
    ->middleware('throttle:public-pages')
    ->name('agent.server-card');
// Current Server Card discovery document for remote MCP clients.
Route::get('/.well-known/mcp.json', [PublicAgentController::class, 'serverCard'])
    ->middleware('throttle:public-pages')
    ->name('agent.server-card-short');
Route::match(['GET', 'POST', 'OPTIONS'], '/mcp', [PublicAgentController::class, 'mcp'])
    ->middleware('throttle:public-pages')
    ->name('agent.mcp');

// Vendor Hall Media (defined before /hall/{id} wildcard)
Route::middleware(['auth', 'tenant.staff', RequirePortalPermission::class.':business.view'])->get('/hall/media', HallMediaManager::class)->name('hall.media');

// Venue Exploration & Showcase
Route::get('/venues', PublicVenues::class)->middleware('throttle:public-pages')->name('public.venues');
Route::get('/marketplace', PublicMarketplace::class)->middleware('throttle:public-pages')->name('marketplace');
Route::get('/venues/{slug}', PublicHallDetails::class)->middleware('throttle:public-pages')->name('public.venue.details');
Route::get('/hall/{slug}', PublicHallDetails::class)->middleware('throttle:public-pages')->name('hall.showcase');
Route::get('/venues/{slug}/chat', HallChat::class)->middleware('throttle:public-pages')->name('public.venue.chat');
Route::get('/hall/{slug}/chat', HallChat::class)->middleware('throttle:public-pages')->name('hall.chat');
Route::redirect('/concierge', '/contact?chat=1')->middleware('throttle:public-pages')->name('public.concierge');
Route::get('/hall-chat/voice/{message}', HallChatVoiceController::class)
    ->whereUuid('message')->middleware('throttle:public-pages')->name('hall-chat.voice');

/*
|--------------------------------------------------------------------------
| Multi-Vendor Marketplace ERP — Authenticated Vendor Staff Routes
|--------------------------------------------------------------------------
*/
// Permission gates mirror PermissionMatrix (including enterprise role aliases)
// so route access, sidebar navigation and Livewire actions agree. The matrix
// fallback also covers legacy accounts whose string role predates Spatie.
// Middleware is referenced as an FQCN string with a permission parameter so
// Laravel can resolve it without a bootstrap alias registration.
Route::middleware(['auth', 'tenant.staff'])->group(function () {
    Route::get('/vendor/listing-inquiries', ListingInquiryInboxController::class)
        ->middleware(RequirePortalPermission::class.':leads.view')
        ->name('vendor.listing-inquiries');
    Route::get('/vendor/fleet', VendorFleetRoster::class)
        ->middleware(RequirePortalPermission::class.':service-bookings.view')
        ->name('vendor.fleet');
    Route::get('/vendor/room-inventory', VendorRoomInventory::class)
        ->middleware(RequirePortalPermission::class.':service-bookings.view')
        ->name('vendor.room-inventory');
    Route::get('/vendor/measurement-templates', MeasurementTemplates::class)
        ->middleware(RequirePortalPermission::class.':service-bookings.view')
        ->name('vendor.measurement-templates');
    Route::get('/vendor/garment-catalog', VendorGarmentCatalog::class)
        ->middleware(RequirePortalPermission::class.':service-bookings.view')
        ->name('vendor.garment-catalog');
    Route::get('/vendor/print-proofs/{version}', PrintProofDownloadController::class)
        ->whereUuid('version')
        ->middleware(RequirePortalPermission::class.':service-bookings.view')
        ->name('vendor.print-proof.download');
    Route::get('/vendor/quotes', VendorQuotesBoard::class)
        ->middleware(RequirePortalPermission::class.':rfq.view')
        ->name('vendor.quotes');
    Route::get('/vendor/bookings', VendorBookingsBoard::class)
        ->middleware(RequirePortalPermission::class.':service-bookings.view')
        ->name('vendor.bookings');
    Route::get('/vendor/services', VendorServicesManager::class)
        ->middleware(RequirePortalPermission::class.':services.view')
        ->name('vendor.services');
    Route::get('/vendor/portfolio', VendorPortfolioManager::class)
        ->middleware(RequirePortalPermission::class.':portfolio.view')
        ->name('vendor.portfolio');
    Route::get('/vendor/locations', VendorLocationsManager::class)
        ->middleware(RequirePortalPermission::class.':locations.view')
        ->name('vendor.locations');
    Route::get('/vendor/finance', VendorFinanceBoard::class)
        ->middleware(RequirePortalPermission::class.':wallet.view')
        ->name('vendor.finance');

    // Staff-only settlement of customer-submitted cash payments. Customer API
    // submissions remain PENDING; only this authenticated, tenant-scoped action
    // may verify a payment and settle the vendor wallet.
    Route::post('/vendor/payments/{payment}/verify', function (string $payment) {
        $user = auth()->user();

        abort_unless($user && $user->tenant_id, 403, 'Unauthorized. Vendor staff access is required.');
        abort_unless(PermissionMatrix::userCan($user, 'payments.verify'), 403, 'Unauthorized. You may not verify service payments.');

        $record = ServicePayment::query()->whereKey($payment)->firstOrFail();

        abort_unless((string) $record->tenant_id === (string) $user->tenant_id, 404, 'Payment not found.');
        abort_unless($record->method === CashOnlyPayments::CASH, 422, 'Only cash payments can be verified here.');
        abort_unless($record->status === 'PENDING', 422, 'Only pending payments can be verified.');

        $result = app(ServiceBookingService::class)->verifyServicePayment($record, (int) $user->id);

        abort_unless(($result['success'] ?? false) === true, 422, $result['message'] ?? 'Payment could not be verified.');

        $message = ! empty($result['already_verified'])
            ? 'This cash payment was already verified. No duplicate ledger entry was created.'
            : 'Cash payment verified. Booking balance and wallet ledger updated.';

        return back()->with('message', $message);
    })->name('vendor.payments.verify');
});

// Multi-vendor Services Marketplace (categories are DB-driven via vendor_categories)
// NOTE: the public /vendor/{slug} catch-all is registered AFTER the vendor ERP
// block further down this file so it can never shadow /vendor/dashboard.
Route::get('/vendors', PublicVendors::class)->middleware('throttle:public-pages')->name('public.vendors');
// Side-by-side comparison (registered BEFORE /vendors/{city}).
Route::get('/vendors/compare', VendorCompare::class)->middleware('throttle:public-pages')->name('public.vendors.compare');
// SEO city + city/category landing pages.
Route::get('/vendors/{city}', PublicVendorCityCategory::class)->middleware('throttle:public-pages')->name('public.vendors.city');
Route::get('/vendors/{city}/{category}', PublicVendorCityCategory::class)->middleware('throttle:public-pages')->name('public.vendors.city-category');

// Visual Gallery, Packages & Menus
Route::get('/gallery', PublicGallery::class)->middleware('throttle:public-pages')->name('public.gallery');
Route::get('/packages', PublicMenus::class)->middleware('throttle:public-pages')->name('public.packages');
Route::get('/menus', PublicMenus::class)->middleware('throttle:public-pages')->name('public.menus');
Route::get('/services', PublicServices::class)->middleware('throttle:public-pages')->name('public.services');
Route::get('/vendor-recruitment', VendorRecruitment::class)->middleware('throttle:public-pages')->name('public.vendor-recruitment');

// Company & Customer Assistance
Route::get('/about', PublicAbout::class)->middleware('throttle:public-pages')->name('public.about');
Route::get('/contact', PublicContact::class)->name('public.contact')->middleware('throttle:public-pages');
Route::get('/faqs', PublicFaqs::class)->middleware('throttle:public-pages')->name('public.faqs');
Route::get('/help', HelpCenter::class)->middleware('throttle:public-pages')->name('help');
Route::get('/check-availability', PublicAvailabilityChecker::class)->name('public.availability')->middleware('throttle:public-availability');
Route::redirect('/availability', '/check-availability', 301);
Route::get('/rsvp', PublicGuestRsvp::class)->name('public.rsvp')->middleware('throttle:public-pages');

// Legal Policies
Route::get('/policies/terms', PublicPolicies::class)->middleware('throttle:public-pages')->name('public.policies.terms');
Route::get('/policies/privacy', PublicPolicies::class)->middleware('throttle:public-pages')->name('public.policies.privacy');
Route::get('/policies/cancellation', PublicPolicies::class)->middleware('throttle:public-pages')->name('public.policies.cancellation');
// Additional legal documents (registered before the optional {policy} catch-all).
Route::get('/policies/vendor-agreement', [PublicLegalDocumentController::class, 'vendorAgreement'])->middleware('throttle:public-pages')->name('public.policies.vendor-agreement');
Route::get('/policies/commission-policy', [PublicLegalDocumentController::class, 'commissionPolicy'])->middleware('throttle:public-pages')->name('public.policies.commission-policy');
Route::get('/policies/subscription-terms', [PublicLegalDocumentController::class, 'subscriptionTerms'])->middleware('throttle:public-pages')->name('public.policies.subscription-terms');
Route::get('/policies/customer-booking-terms', [PublicLegalDocumentController::class, 'customerBookingTerms'])->middleware('throttle:public-pages')->name('public.policies.customer-booking-terms');
Route::get('/policies/{policy?}', PublicPolicies::class)->middleware('throttle:public-pages')->name('public.policies');
Route::get('/terms', function () {
    return redirect()->route('public.policies', ['policy' => 'terms']);
})->name('terms');
Route::get('/privacy', function () {
    return redirect()->route('public.policies', ['policy' => 'privacy']);
})->name('privacy');
Route::get('/cancellation', function () {
    return redirect()->route('public.policies', ['policy' => 'cancellation']);
})->name('cancellation');
Route::get('/refund', function () {
    return redirect()->route('public.policies', ['policy' => 'refund']);
})->name('refund');

/*
|--------------------------------------------------------------------------
| 2. Customer Portal Authentication & Experience
|--------------------------------------------------------------------------
*/
Route::prefix('customer')->group(function () {
    Route::get('/login', CustomerLogin::class)->name('customer.login')->middleware('throttle:reload-protection');
    Route::get('/register', CustomerRegister::class)->name('customer.register')->middleware('throttle:reload-protection');
});

Route::middleware(['auth', 'portal.role:ROLE_CUSTOMER'])->prefix('customer')->group(function () {
    Route::get('/dashboard', CustomerDashboard::class)->name('customer.dashboard');
    Route::get('/bookings', CustomerDashboard::class)->name('customer.bookings');
    Route::get('/events', CustomerEventWorkspace::class)->name('customer.events');
    Route::get('/favorites', CustomerFavorites::class)->name('customer.favorites');
    Route::get('/rfq/new', MultiVendorRfq::class)->name('customer.rfq.multi');
});

/*
|--------------------------------------------------------------------------
| 3. Unified & Vendor Authentication Routes (Livewire + Native HTTP POST)
|--------------------------------------------------------------------------
*/
Route::get('/login', Login::class)->name('login')->middleware('throttle:public-pages');
Route::get('/register', Register::class)->name('register')->middleware('throttle:public-pages');

$authenticatePortalRequest = function (Request $request) {
    $credentials = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required', 'string'],
    ]);

    $throttleKey = Str::lower($credentials['email']).'|'.$request->ip();

    if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
        $seconds = RateLimiter::availableIn($throttleKey);

        return back()->withErrors([
            'email' => "Aap dobara se login koshish nahi kar saktay. Baraye meherbani {$seconds} seconds intezar karein. (Too many login attempts. Please try again in {$seconds} seconds.)",
        ])->withInput($request->only('email'));
    }

    $action = $request->routeIs('customer.login.perform') ? 'customer_login' : 'login';
    if (! Turnstile::verify($request->input('turnstile_token'), $action)) {
        RateLimiter::hit($throttleKey, 60);

        return back()->withErrors(['turnstileToken' => Turnstile::MESSAGE])
            ->withInput($request->only('email'));
    }

    $error = PortalLogin::attempt($credentials, $request->boolean('remember'), $throttleKey);

    if ($error === null) {
        $user = Auth::user();
        $user->recordLogin();

        // Honor the stored intended URL (e.g. a marketplace page the guest
        // came from), falling back to the portal home.
        return redirect()->intended(route($user->portalHomeRoute()))->with('message', "Welcome back, {$user->name}!");
    }

    return back()->withErrors([
        'email' => $error,
    ])->withInput($request->only('email'));
};

Route::post('/login', $authenticatePortalRequest)->name('login.perform')->middleware('throttle:reload-protection');
Route::post('/customer/login', $authenticatePortalRequest)->name('customer.login.perform')->middleware('throttle:reload-protection');

// POST-only: a GET logout is CSRF-able and can be triggered by a crafted
// image/link, silently terminating a victim's session.
Route::post('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('login')->with('message', 'You have been signed out successfully.');
})->middleware('auth')->name('logout');

Route::middleware(['auth'])->prefix('account')->group(function () {
    Route::get('/support', SupportCenter::class)->name('support.center');
    Route::get('/referrals', ReferralCenter::class)->name('referrals.center');
});

/*
|--------------------------------------------------------------------------
| 3.6 API Token Management (Mobile / Partner Integrations)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->prefix('account/api-tokens')->group(function () {
    Route::get('/', [ApiTokenController::class, 'index'])->name('account.api-tokens.index');
    Route::post('/', [ApiTokenController::class, 'store'])->name('account.api-tokens.store');
    Route::delete('/{id}', [ApiTokenController::class, 'destroy'])->name('account.api-tokens.destroy');
});

/*
|--------------------------------------------------------------------------
| 3.5 Password Reset & Email Verification Routes
|--------------------------------------------------------------------------
*/
Route::get('/password/forgot', ForgotPassword::class)->name('password.forgot')->middleware('throttle:reload-protection');
Route::get('/password/reset', ResetPassword::class)->name('password.reset')->middleware('throttle:reload-protection');
Route::get('/verify/email', VerifyEmail::class)->name('verify.email')->middleware('throttle:reload-protection');
Route::get('/2fa/setup', TwoFactorAuthComponent::class)->name('2fa.setup')->middleware('auth');
Route::get('/2fa/verify', TwoFactorAuthComponent::class)->name('2fa.verify')->middleware('auth');

/*
|--------------------------------------------------------------------------
| 4. Vendor ERP Management Suite (Protected by Auth & Tenant Staff Guard)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'tenant.staff'])->group(function () {
    Route::middleware('portal.role:ROLE_TENANT_OWNER,ROLE_MANAGER,ROLE_ACCOUNTANT')->group(function () {
        // Primary vendor dashboard. The route keeps the legacy "dashboard"
        // name because the ERP layout, the login redirect and the customer
        // dashboard all link to route('dashboard').
        Route::get('/dashboard', Dashboard::class)->name('dashboard');

        // Category-specific dashboards
        Route::get('/vendor/dashboard/photography', PhotographerDashboard::class)
            ->name('vendor.dashboard.photography')
            ->middleware('portal.role:ROLE_TENANT_OWNER,ROLE_MANAGER');

        Route::get('/vendor/dashboard/catering', CatererDashboard::class)
            ->name('vendor.dashboard.catering')
            ->middleware('portal.role:ROLE_TENANT_OWNER,ROLE_MANAGER');

        Route::get('/vendor/dashboard/decoration', DecoratorDashboard::class)
            ->name('vendor.dashboard.decoration')
            ->middleware('portal.role:ROLE_TENANT_OWNER,ROLE_MANAGER');

        Route::get('/vendor/dashboard/beauty-bridal', BeautyBridalDashboard::class)
            ->name('vendor.dashboard.beauty-bridal')
            ->middleware('portal.role:ROLE_TENANT_OWNER,ROLE_MANAGER');

        Route::get('/vendor/dashboard/wedding-planners', WeddingPlannerDashboard::class)
            ->name('vendor.dashboard.wedding-planners')
            ->middleware('portal.role:ROLE_TENANT_OWNER,ROLE_MANAGER');

        // Generic dashboard (fallback)
        Route::get('/vendor/dashboard', Dashboard::class)->name('vendor.dashboard.generic');
    });

    Route::middleware('portal.role:ROLE_TENANT_OWNER,ROLE_MANAGER,ROLE_ACCOUNTANT,ROLE_FRONT_DESK,ROLE_BOOKING_MANAGER,ROLE_FLOOR_STAFF,ROLE_CHEF')->get('/calendar', CalendarShiftGrid::class)->name('calendar');
    Route::middleware(RequirePortalPermission::class.':kitchen.view')->get('/kitchen-kots', KitchenKotBoard::class)->name('kitchen.board');
    Route::middleware(RequirePortalPermission::class.':utilities.view')->get('/utility-fuel', UtilityFuelTracker::class)->name('utility.fuel');
    Route::middleware(RequirePortalPermission::class.':floor-plans.view')->get('/seating-planner', FloorPlanDesigner::class)->name('seating.planner');
    Route::middleware(RequirePortalPermission::class.':rsvps.view')->get('/whatsapp-rsvps', WhatsAppRsvpManager::class)->name('whatsapp.rsvp');
    Route::middleware(RequirePortalPermission::class.':staff.manage')->get('/staff', StaffManager::class)->name('staff');
    Route::middleware(RequirePortalPermission::class.':staff.attendance')->get('/staff/attendance', StaffAttendance::class)->name('staff.attendance');
    Route::middleware(RequirePortalPermission::class.':staff.attendance')->get('/staff/attendance/calendar', AttendanceCalendar::class)->name('staff.attendance.calendar');
    Route::middleware(RequirePortalPermission::class.':payroll.manage')->get('/staff/payroll', StaffPayroll::class)->name('staff.payroll');
    Route::middleware(RequirePortalPermission::class.':inventory.view')->get('/inventory', InventoryTracker::class)->name('inventory');
    Route::middleware(RequirePortalPermission::class.':packages.view')->get('/catering-packages', PackageManager::class)->name('packages.manager');
    Route::middleware(RequirePortalPermission::class.':expenses.view')->get('/expenses', ExpenseTracker::class)->name('expenses');
    Route::middleware(['auth', 'tenant.staff'])->get('/notifications', NotificationCenter::class)->name('notifications');
    // Vendor subscription portal: CASH renewal request, cancellation at period end.
    Route::middleware(['auth', 'tenant.staff'])->get('/account/subscription', SubscriptionPortal::class)->name('subscription.portal');
    // Category-specific vendor operations (13 non-hall categories).
    Route::middleware(['auth', 'tenant.staff'])->get('/vendor/operations', VendorCategoryOperations::class)->name('vendor.operations');
    Route::middleware(['auth', 'tenant.staff'])->get('/vendor/custom-domain', CustomDomainManager::class)->name('vendor.custom-domain');
    // Weekly + date-specific availability used by the marketplace date filter.
    Route::middleware(['auth', 'tenant.staff'])->get('/vendor/availability', VendorAvailabilityManager::class)->name('vendor.availability');
    Route::get('/vendor/settings/listing', VendorMarketplaceListing::class)->name('vendor.marketplace-listing');
});

/*
|--------------------------------------------------------------------------
| 4.1 Public Vendor Profile (registered after the vendor ERP routes so the
|     /vendor/{slug} catch-all can never shadow /vendor/dashboard)
|--------------------------------------------------------------------------
*/
Route::get('/vendor/{slug}', PublicVendorProfile::class)->middleware('throttle:public-pages')->name('public.vendor-profile');
Route::get('/vendor/{slug}/request-quote', VendorQuoteRequest::class)->middleware(['auth', 'throttle:public-pages'])->name('public.vendor-quote');
Route::get('/vendor/{slug}/book', DirectBooking::class)->middleware(['auth', 'throttle:public-pages'])->name('public.vendor-book');

// White-label vendor microsite — the vendor's own branded website.
Route::get('/site/{slug}', WhiteLabelSite::class)->middleware('throttle:public-pages')->name('public.vendor-site');

/*
|--------------------------------------------------------------------------
| 5. Platform Super Administration Console (Protected by Auth)
|--------------------------------------------------------------------------
*/
// Platform commission cash collections — authorized platform finance + super admin.
Route::middleware(['auth', RequirePortalPermission::class.':commissions.manage'])
    ->get('/admin/commissions', CommissionCollections::class)
    ->name('admin.commissions');

Route::middleware(['auth', 'super.admin'])->prefix('admin')->group(function () {
    Route::get('/', AdminDashboard::class)->name('admin.dashboard');
    Route::get('/dashboard', AdminDashboard::class);
    // Marketplace taxonomy management (hierarchical categories/subcategories).
    Route::get('/categories', AdminCategoryManager::class)->name('admin.categories');
    Route::get('/referrals', ReferralAdmin::class)->name('admin.referrals');
    Route::get('/custom-domains', CustomDomainAdmin::class)->name('admin.custom-domains');
    Route::get('/vendor-recruitment', VendorRecruitmentAdmin::class)->name('admin.vendor-recruitment');
    Route::get('/vendor-recruitment/{application}/documents/{document}', VendorRecruitmentDocumentController::class)
        ->whereNumber('document')
        ->name('admin.vendor-recruitment.document');

    // Payout approvals are platform money movement: super admin only. Vendors
    // may request payouts but can never process them.
    Route::get('/vendor-payouts', function () {
        return view('livewire.vendor-payout-review', [
            'payouts' => VendorPayout::query()
                ->with(['tenant:id,name', 'processor:id,name'])
                ->orderByDesc('requested_at')
                ->limit(50)
                ->get(),
        ])->layout('components.layouts.app', ['title' => 'Vendor Payout Approvals — Platform Admin']);
    })->name('admin.vendor-payouts');

    Route::post('/vendor-payouts/{payout}/process', function (string $payout) {
        $user = auth()->user();

        abort_unless($user && $user->isSuperAdmin(), 403, 'Only the platform super admin may process vendor payouts.');

        $record = VendorPayout::query()->whereKey($payout)->firstOrFail();

        $processed = app(ServiceBookingService::class)->processVendorPayout($record, (int) $user->id);

        AuditLog::log(
            'VENDOR_PAYOUT_PROCESSED',
            sprintf(
                'Vendor payout %s (%s PKR) processed for tenant %s by super admin %s.',
                $processed->reference ?? $processed->id,
                number_format((float) $processed->amount, 2),
                $processed->tenant_id,
                $user->email ?? (string) $user->id
            ),
            (string) $processed->tenant_id,
            VendorPayout::class,
            (string) $processed->id
        );

        return back()->with('message', 'Payout marked as paid and wallet debited.');
    })->name('admin.vendor-payouts.process');
});

/*
|--------------------------------------------------------------------------
| 6. Authoritative Printable & Downloadable Documents
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->prefix('documents')->name('documents.')->group(function () {
    Route::get('/agreement/{id}', [DocumentController::class, 'bookingAgreement'])->name('agreement');
    Route::get('/receipt/{id}', [DocumentController::class, 'paymentReceipt'])->name('receipt');
    Route::get('/kot/{id}', [DocumentController::class, 'kitchenKot'])->name('kot');
    Route::get('/quotation/{id}', [DocumentController::class, 'bookingQuotation'])->name('quotation');
    Route::get('/invoice/{id}', [DocumentController::class, 'taxInvoice'])->name('invoice');
    Route::get('/salary-slip/{id}', [DocumentController::class, 'salarySlip'])->name('salary-slip');
    Route::get('/vendor-payment-proof/{id}', [DocumentController::class, 'vendorPaymentProof'])->name('vendor-payment-proof');
});

/*
|--------------------------------------------------------------------------
| 6b. Report Exports (CSV + PDF) - permission-checked and tenant-scoped
|--------------------------------------------------------------------------
*/
Route::middleware('auth')
    ->get('/reports/payments.csv', [ReportExportController::class, 'payments'])
    ->name('reports.payments.export');

Route::middleware('auth')
    ->get('/reports/bookings.csv', [ReportExportController::class, 'bookings'])
    ->name('reports.bookings.export');

Route::middleware('auth')
    ->get('/reports/payments.pdf', [ReportExportController::class, 'paymentsPdf'])
    ->name('reports.payments.pdf');

Route::middleware('auth')
    ->get('/reports/bookings.pdf', [ReportExportController::class, 'bookingsPdf'])
    ->name('reports.bookings.pdf');

/*
|--------------------------------------------------------------------------
| 7. Meta WhatsApp Cloud API 2-Way Webhook
|--------------------------------------------------------------------------
*/
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->middleware('throttle:120,1');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'handle'])->middleware('throttle:120,1');

/*
|--------------------------------------------------------------------------
| 8. REST API for Mobile Apps & Third-Party Integrations
|--------------------------------------------------------------------------
|
| The API now lives in routes/api.php (registered as /api/*) with a real
| bearer-token guard, fail-closed authorization and idempotent webhooks.
| The previous session-only /api/v1 group in this file was removed because
| it applied no tenant scoping when the caller was unauthenticated.
|
*/
