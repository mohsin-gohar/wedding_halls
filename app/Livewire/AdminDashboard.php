<?php

namespace App\Livewire;

use App\Exceptions\SlotAlreadyBookedException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\ContactInquiry;
use App\Models\Hall;
use App\Models\PageVisit;
use App\Models\Payment;
use App\Models\PlatformTask;
use App\Models\ServiceBooking;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorWallet;
use App\Models\Venue;
use App\Services\BookingService;
use App\Services\ContactInquiryFollowup;
use App\Services\MarketplaceListingService;
use App\Services\NotificationService;
use App\Services\PlatformAnalyticsService;
use App\Services\PlatformRevenueService;
use App\Services\SubscriptionLifecycleService;
use App\Services\SubscriptionProrationService;
use App\Services\SubscriptionService;
use App\Support\PlatformMetrics;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app', ['title' => 'Super Admin Console — Riwaj Grand'])]
class AdminDashboard extends Component
{
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'vendors'; // vendors, tasks, traffic, plans, payments, halls, bookings, users, analytics, audit

    public string $chartTimeframe = 'MONTHLY'; // WEEKLY, MONTHLY, YEARLY

    public string $chartMetric = 'gmv'; // gmv, bookings

    public function setChartTimeframe(string $tf): void
    {
        $this->chartTimeframe = $tf;
    }

    public function setChartMetric(string $m): void
    {
        $this->chartMetric = $m;
    }

    public ?string $feedbackMessage = null;

    public ?string $errorMessage = null;

    // Platform Tasks Management (Super Admin Tasks & Action Items)
    public string $newTaskTitle = '';

    public string $newTaskCategory = 'GENERAL'; // VENDOR_ONBOARDING, TRAFFIC_MONITOR, PAYMENT_REVIEW, GENERAL

    public string $newTaskPriority = 'MEDIUM'; // HIGH, MEDIUM, LOW

    public string $newTaskDueDate = '';

    public string $newTaskNotes = '';

    public string $inquiryStatusFilter = 'NEW';

    // Platform Traffic & Operations Control Center
    public bool $vendorRegistrationOpen = true;

    public bool $marketplaceEnabled = true;

    public string $announcementBanner = '';

    // SaaS Plan Form (CRUD)
    public bool $showPlanModal = false;

    public bool $isEditingPlan = false;

    public ?int $editingPlanId = null;

    public string $planName = '';

    public string $planSlug = '';

    public string $planDescription = '';

    public float $planPriceWeekly = 5000;

    public float $planPriceMonthly = 15000;

    public float $planPriceYearly = 150000;

    public int $planMaxHalls = 1;

    public int $planMaxStaff = 3;

    public int $planMaxEmployees = -1;

    public int $planMaxHallMedia = -1;

    public int $planMaxBookings = 20;

    public ?float $planCommissionRate = null;

    public int $planMaxBranches = 1;

    public int $planMaxPortfolioItems = 50;

    public string $planSupportLevel = 'community';

    public bool $planHasKot = true;

    public bool $planHasWhatsapp = false;

    public bool $planHasCustomDomain = false;

    public bool $planHasAccounting = true;

    // Vendor Provisioning Form (Super Admin Onboarding)
    public bool $showProvisionModal = false;

    public string $newBusinessName = '';

    public string $newCity = 'Lahore';

    public string $newAddress = '';

    public int $newMinCapacity = 150;

    public int $newMaxCapacity = 750;

    public float $newBaseRent = 175000;

    public string $newTagline = '';

    public string $newOwnerName = '';

    public string $newOwnerEmail = '';

    public string $newOwnerPassword = '';

    public string $newOwnerPhone = '';

    public ?int $newPlanId = null;

    // Vendor Edit Form (CRUD)
    public bool $showEditVendorModal = false;

    public ?string $editingVendorId = null;

    public string $editVendorName = '';

    public string $editVendorCity = '';

    public string $editVendorAddress = '';

    public string $editVendorPhone = '';

    public string $editVendorEmail = '';

    public ?int $editVendorPlanId = null;

    public string $editVendorExpiresAt = '';

    // Hall Edit Form (CRUD)
    public bool $showEditHallModal = false;

    public ?string $editingHallId = null;

    public string $editHallName = '';

    public string $editHallCity = 'Lahore';

    public int $editHallMinCapacity = 150;

    public int $editHallMaxCapacity = 750;

    public float $editHallBaseRent = 175000;

    public bool $editHallIsActive = true;

    // Handover Credentials Card
    public ?array $provisionedCredentials = null;

    // User Directory & Access Management (Filters)
    public string $userSearch = '';

    public string $userRoleFilter = 'ALL';

    public string $userStatusFilter = 'ALL';

    public function mount()
    {
        $this->ensureSuperAdmin();

        if (request()->has('tab')) {
            $requestedTab = (string) request()->query('tab');

            // SaaS billing tabs are hidden while the launch promotion keeps
            // the platform free for hall owners.
            if (in_array($requestedTab, ['plans', 'payments'], true) && ! $this->billingEnabled()) {
                $requestedTab = 'vendors';
            }

            $this->activeTab = $requestedTab;
        }

        $this->vendorRegistrationOpen = Cache::get(
            'platform_vendor_registration_open',
            (bool) config('platform.vendor_registration_open', true)
        );
        $this->marketplaceEnabled = Cache::get('platform_marketplace_enabled', true);
        $this->announcementBanner = Cache::get('platform_announcement', '');
        $this->newTaskDueDate = Carbon::now()->addDays(2)->format('Y-m-d');
    }

    /**
     * Reconcile operational work only after an explicit Super Admin action.
     * Merely opening the console must never create tasks for real records.
     */
    public function recoverInboxTasks(): void
    {
        $this->ensureSuperAdmin();
        $this->feedbackMessage = null;
        $this->errorMessage = null;

        $result = Cache::lock('platform:recover-inbox-tasks', 120)->get(function (): array {
            $createdKyc = 0;
            $attemptedKyc = 0;
            $createdInquiries = 0;
            $failed = 0;

            // Keep historical KYC title matching unchanged; do not infer a
            // new tenant association for legacy unlinked tasks.
            Tenant::where('verification_status', 'PENDING')->chunkById(100, function ($tenants) use (&$createdKyc, &$attemptedKyc, &$failed): bool {
                foreach ($tenants as $tenant) {
                    $title = 'KYC: Verify '.$tenant->name;
                    if (PlatformTask::where('title', $title)->where('is_completed', false)->exists()) {
                        continue;
                    }

                    if ($attemptedKyc >= 50) {
                        return false;
                    }

                    $attemptedKyc++;
                    try {
                        $created = DB::transaction(function () use ($tenant): bool {
                            $current = Tenant::query()->lockForUpdate()->find($tenant->id);
                            if (! $current || $current->verification_status !== 'PENDING') {
                                return false;
                            }

                            $title = 'KYC: Verify '.$current->name;
                            if (PlatformTask::where('title', $title)->where('is_completed', false)->exists()) {
                                return false;
                            }

                            PlatformTask::create([
                                'title' => $title,
                                'category' => 'VENDOR_ONBOARDING',
                                'priority' => 'HIGH',
                                'due_date' => now()->addDay()->toDateString(),
                                'notes' => 'Pending marketplace listing for '.$current->city.'. Approve only after documents and photos check out.',
                                'created_by_user_id' => Auth::id(),
                                'is_completed' => false,
                            ]);

                            return true;
                        });
                        $createdKyc += (int) $created;
                    } catch (\Throwable $e) {
                        $failed++;
                        Log::warning('KYC task recovery failed.', [
                            'tenant_id' => $tenant->id,
                            'exception_type' => $e::class,
                        ]);
                    }
                }

                return $attemptedKyc < 50;
            });

            // The inbox remains visible regardless of task creation. Never
            // match historical inquiries by their non-unique display titles.
            ContactInquiry::where('status', 'NEW')->whereDoesntHave('followupTask')
                ->oldest()->orderBy('id')->limit(50)->get()
                ->each(function (ContactInquiry $inquiry) use (&$createdInquiries, &$failed): void {
                    try {
                        $task = app(ContactInquiryFollowup::class)->ensureTask($inquiry, Auth::id());
                        $createdInquiries += (int) ($task?->wasRecentlyCreated ?? false);
                    } catch (\Throwable $e) {
                        $failed++;
                        Log::warning('Contact inquiry task recovery failed.', [
                            'inquiry_id' => $inquiry->id,
                            'exception_type' => $e::class,
                        ]);
                    }
                });

            AuditLog::log('RECOVER_PLATFORM_TASKS', "Recovered {$createdKyc} KYC and {$createdInquiries} inquiry tasks; {$failed} task writes failed.");

            return [$createdKyc, $createdInquiries, $failed];
        });

        if ($result === false) {
            $this->errorMessage = 'Task recovery is already running. Please wait and refresh the task desk.';

            return;
        }

        [$kyc, $inquiries, $failed] = $result;
        $this->feedbackMessage = "Recovered {$kyc} KYC and {$inquiries} inquiry tasks.";
        if ($failed > 0) {
            $this->errorMessage = "{$failed} task writes failed. The original records remain available; retry recovery.";
        }
    }

    /**
     * Livewire actions are sent to the shared /livewire/update endpoint, which
     * is not covered by the admin route middleware. Re-checking the role on
     * every hydration closes the window where a demoted account could keep
     * using an already-loaded console.
     */
    public function hydrate(): void
    {
        $this->ensureSuperAdmin();
    }

    private function ensureSuperAdmin(): void
    {
        $user = Auth::user();

        if (! $user || ! $user->isSuperAdmin()) {
            abort(403, 'Access denied. You do not possess Super Admin administrative privileges.');
        }
    }

    /**
     * The launch promotion runs the whole platform on a complimentary basis
     * for hall owners. While that window is active the SaaS plan engine and
     * its payment approvals are withheld from the console.
     */
    private function billingEnabled(): bool
    {
        return (bool) config('platform.billing_enabled', false);
    }

    /**
     * Server-side gate for direct Livewire calls: hiding a Blade button is not
     * an access control. Returns true when the caller must stop.
     */
    private function billingBlocked(): bool
    {
        if ($this->billingEnabled()) {
            return false;
        }

        $this->errorMessage = 'SaaS billing is disabled during the free launch period — every hall ships at no charge.';

        return true;
    }

    #[On('set-admin-tab')]
    public function setTab(string $tab)
    {
        if (in_array($tab, ['plans', 'payments'], true) && ! $this->billingEnabled()) {
            $this->feedbackMessage = 'SaaS billing is disabled during the free launch period — every hall ships at no charge.';

            return;
        }

        $this->activeTab = $tab;
        $this->feedbackMessage = null;
        $this->errorMessage = null;
    }

    // ==========================================
    // 0. PLATFORM TASKS & TO-DO MANAGEMENT
    // ==========================================
    public function updatedInquiryStatusFilter(): void
    {
        if ($this->inquiryStatusFilter !== 'ALL' && ! in_array($this->inquiryStatusFilter, ContactInquiry::STATUSES, true)) {
            $this->inquiryStatusFilter = 'NEW';
        }

        $this->resetPage('inquiryPage');
    }

    public function setInquiryStatus(string $inquiryId, string $status): void
    {
        $this->ensureSuperAdmin();
        abort_unless(in_array($status, ContactInquiry::STATUSES, true), 422);

        DB::transaction(function () use ($inquiryId, $status): void {
            $inquiry = ContactInquiry::query()->lockForUpdate()->findOrFail($inquiryId);
            if ($inquiry->status === $status) {
                return;
            }

            $previous = $inquiry->status;
            $inquiry->update(['status' => $status]);
            $inquiry->followupTask()->update([
                'is_completed' => $status !== 'NEW',
                'completed_at' => $status === 'NEW' ? null : now(),
            ]);
            AuditLog::log('UPDATE_CONTACT_INQUIRY_STATUS', "Changed contact inquiry status from {$previous} to {$status}.", null, 'CONTACT_INQUIRY', $inquiry->id);
        });

        if ($status === 'NEW') {
            // Reopened inquiries are actionable immediately, even if the
            // previous task creation failed. The inbox is still durable.
            $inquiry = ContactInquiry::findOrFail($inquiryId);
            try {
                app(ContactInquiryFollowup::class)->ensureTask($inquiry, Auth::id());
            } catch (\Throwable $e) {
                Log::warning('Reopened contact inquiry task recovery failed.', [
                    'inquiry_id' => $inquiryId,
                    'exception_type' => $e::class,
                ]);
            }
        }

        $this->resetPage('inquiryPage');
        $this->errorMessage = null;
        $this->feedbackMessage = 'Inquiry status updated.';
    }

    public function addTask(): void
    {
        $this->validate([
            'newTaskTitle' => 'required|string|min:3|max:180',
            'newTaskCategory' => 'required|string|max:60',
            'newTaskPriority' => 'required|in:HIGH,MEDIUM,LOW',
            'newTaskDueDate' => 'nullable|date',
        ]);

        PlatformTask::create([
            'title' => trim($this->newTaskTitle),
            'category' => $this->newTaskCategory,
            'priority' => $this->newTaskPriority,
            'due_date' => ! empty($this->newTaskDueDate) ? $this->newTaskDueDate : null,
            'notes' => $this->newTaskNotes,
            'created_by_user_id' => Auth::id(),
            'is_completed' => false,
        ]);

        AuditLog::log('CREATE_PLATFORM_TASK', "Created administrative task: {$this->newTaskTitle}");

        $this->newTaskTitle = '';
        $this->newTaskNotes = '';
        $this->feedbackMessage = 'Super Admin task added successfully.';
    }

    public function toggleTask(string $taskId): void
    {
        $this->ensureSuperAdmin();
        $task = PlatformTask::findOrFail($taskId);
        if ($task->contact_inquiry_id !== null) {
            $this->errorMessage = 'Update the linked inquiry in the concierge inbox instead.';

            return;
        }

        $task->is_completed = ! $task->is_completed;
        $task->completed_at = $task->is_completed ? now() : null;
        $task->save();

        AuditLog::log('TOGGLE_PLATFORM_TASK', "Updated status of task [{$task->title}] to ".($task->is_completed ? 'COMPLETED' : 'PENDING'));
        $this->feedbackMessage = 'Task updated.';
    }

    public function deleteTask(string $taskId): void
    {
        $this->ensureSuperAdmin();
        $task = PlatformTask::findOrFail($taskId);
        if ($task->contact_inquiry_id !== null) {
            $this->errorMessage = 'Linked follow-up tasks are retained as inquiry history.';

            return;
        }

        $title = $task->title;
        $task->delete();

        AuditLog::log('DELETE_PLATFORM_TASK', "Deleted task [{$title}]");
        $this->feedbackMessage = 'Task removed.';
    }

    public function toggleRegistrationStatus(): void
    {
        $this->vendorRegistrationOpen = ! $this->vendorRegistrationOpen;
        Cache::put('platform_vendor_registration_open', $this->vendorRegistrationOpen);
        AuditLog::log('TOGGLE_REGISTRATION_STATUS', 'Vendor public registration set to '.($this->vendorRegistrationOpen ? 'OPEN' : 'CLOSED'));
        $this->feedbackMessage = 'Vendor Registration is now '.($this->vendorRegistrationOpen ? 'OPEN for all new marquees' : 'CLOSED temporarily');
    }

    public function toggleMarketplaceStatus(): void
    {
        $this->marketplaceEnabled = ! $this->marketplaceEnabled;
        Cache::put('platform_marketplace_enabled', $this->marketplaceEnabled);
        AuditLog::log('TOGGLE_MARKETPLACE_STATUS', 'Public marketplace visibility set to '.($this->marketplaceEnabled ? 'ACTIVE' : 'PAUSED'));
        $this->feedbackMessage = 'Public Marketplace visibility is now '.($this->marketplaceEnabled ? 'ACTIVE' : 'PAUSED (Maintenance)');
    }

    public function saveAnnouncement(): void
    {
        $this->validate([
            'announcementBanner' => 'nullable|string|max:500',
        ]);

        Cache::put('platform_announcement', trim($this->announcementBanner));
        AuditLog::log('UPDATE_ANNOUNCEMENT', "Updated platform announcement banner: {$this->announcementBanner}");
        $this->feedbackMessage = 'Platform announcement updated.';
    }

    // ==========================================
    // 1. VENDOR / TENANT CRUD
    // ==========================================
    public function openProvisionModal()
    {
        $this->resetProvisionForm();
        $firstPlan = $this->billingEnabled() ? SubscriptionPlan::where('is_active', true)->first() : null;
        $this->newPlanId = $firstPlan ? $firstPlan->id : null;
        $this->showProvisionModal = true;
    }

    public function closeProvisionModal()
    {
        $this->showProvisionModal = false;
    }

    public function resetProvisionForm()
    {
        $this->newBusinessName = '';
        $this->newCity = 'Lahore';
        $this->newAddress = '';
        $this->newMinCapacity = 150;
        $this->newMaxCapacity = 750;
        $this->newBaseRent = 175000;
        $this->newTagline = '';
        $this->newOwnerName = '';
        $this->newOwnerEmail = '';
        $this->newOwnerPassword = '';
        $this->newOwnerPhone = '';
    }

    public function provisionHallAccount()
    {
        $this->validate([
            'newPlanId' => 'nullable|exists:subscription_plans,id',
            'newBusinessName' => 'required|string|min:3|max:120',
            'newCity' => 'required|string|max:60',
            'newAddress' => 'nullable|string|max:255',
            'newMinCapacity' => 'required|integer|min:20',
            'newMaxCapacity' => 'required|integer|min:50|gte:newMinCapacity',
            'newBaseRent' => 'required|numeric|min:10000',
            'newOwnerName' => 'required|string|min:3|max:100',
            'newOwnerEmail' => 'required|email|unique:users,email',
            'newOwnerPassword' => 'required|string|min:8',
            'newOwnerPhone' => 'required|string|min:8|max:30',
        ]);

        $plan = $this->billingEnabled()
            ? ($this->newPlanId ? SubscriptionPlan::find($this->newPlanId) : SubscriptionPlan::first())
            : null;

        // 1. Create Tenant with unique slug and subdomain
        $baseSlug = Str::slug($this->newBusinessName);
        $slug = $baseSlug;
        $counter = 1;
        while (Tenant::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$counter++;
        }

        $baseSubdomain = Str::slug($this->newBusinessName);
        $subdomain = $baseSubdomain;
        $subCounter = 1;
        while (Tenant::where('subdomain', $subdomain)->exists()) {
            $subdomain = $baseSubdomain.'-'.$subCounter++;
        }

        // A missing street is not permission to invent a public location.
        $address = trim($this->newAddress);
        $address = $address !== '' ? $address : null;

        // 4. Default luxury services catalog from config
        $defaultServices = config('hall.default_services');

        [$tenant, $hall] = DB::transaction(function () use ($plan, $slug, $subdomain, $defaultServices, $address) {
            $tenant = Tenant::create([
                'name' => $this->newBusinessName,
                'slug' => $slug,
                'subdomain' => $subdomain,
                'email' => $this->newOwnerEmail,
                'phone' => $this->newOwnerPhone,
                'city' => $this->newCity,
                'address' => $address,
                'subscription_plan_id' => $plan ? $plan->id : null,
                'subscription_status' => 'ACTIVE',
                'verification_status' => 'APPROVED',
                'is_active' => true,
                'subscription_starts_at' => Carbon::now(),
                'subscription_expires_at' => Carbon::now()->addDays(
                    (int) config('platform.free_access_days', 30)
                ),
                'currency' => 'PKR',
            ]);

            // 2. Create Venue Admin User
            $user = User::create([
                'tenant_id' => $tenant->id,
                'name' => $this->newOwnerName,
                'email' => $this->newOwnerEmail,
                'phone' => $this->newOwnerPhone,
                'password' => Hash::make($this->newOwnerPassword),
                'role' => 'ROLE_TENANT_OWNER',
            ]);
            if (method_exists($user, 'assignRole')) {
                $user->assignRole('ROLE_TENANT_OWNER');
            }

            // 3. Create Venue with unique slug
            $baseVenueSlug = Str::slug($this->newBusinessName);
            $venueSlug = $baseVenueSlug;
            $vCounter = 1;
            while (Venue::where('slug', $venueSlug)->exists()) {
                $venueSlug = $baseVenueSlug.'-'.$vCounter++;
            }
            $venue = Venue::create([
                'tenant_id' => $tenant->id,
                'name' => $this->newBusinessName.' Complex',
                'slug' => $venueSlug.'-venue',
                'city' => $this->newCity,
                'area' => null,
                'address' => $address,
                'phone' => $this->newOwnerPhone,
                'email' => $this->newOwnerEmail,
                'description' => "Premier hospitality venue hosting royal weddings, banquets, and executive functions in {$this->newCity}.",
                'is_active' => true,
            ]);

            // 5. Create Hall
            $hall = Hall::create([
                'tenant_id' => $tenant->id,
                'venue_id' => $venue->id,
                'name' => $this->newBusinessName,
                'tagline' => $this->newTagline ?: "Exquisite Celebrations & Royal Banquets in {$this->newCity}",
                'min_capacity' => $this->newMinCapacity,
                'max_capacity' => $this->newMaxCapacity,
                'base_rent' => $this->newBaseRent,
                'description' => null,
                'operating_hours' => 'Morning: 11:30 AM - 3:30 PM | Evening: 7:00 PM - 12:00 AM',
                'policies' => "1. 50% Token advance required to atomically secure wedding date.\n2. Music permissible till 10:00 PM per city banquet bylaws.\n3. Outside catering permitted with kitchen NOC.",
                'cover_image' => null,
                'images' => [],
                'videos' => [],
                'services' => $defaultServices,
                'is_active' => true,
            ]);

            return [$tenant, $hall];
        });

        AuditLog::log(
            'HALL_PROVISIONED',
            "Super Admin provisioned new Hall [{$this->newBusinessName}] and created Venue Admin account for [{$this->newOwnerEmail}].",
            $tenant->id,
            'Hall',
            $hall->id
        );

        // Return only non-secret login details; never retain a provisioned password in Livewire state.
        $this->provisionedCredentials = [
            'business_name' => $this->newBusinessName,
            'city' => $this->newCity,
            'owner_name' => $this->newOwnerName,
            'email' => $this->newOwnerEmail,
            'phone' => $this->newOwnerPhone,
            'login_url' => url('/login'),
            'hall_id' => $hall->id,
            'hall_url' => route('hall.showcase', $hall->slug),
        ];

        // Clear password field for security
        $this->newOwnerPassword = '';

        $this->showProvisionModal = false;
        $this->feedbackMessage = "Hall [{$this->newBusinessName}] registered successfully! Share the login details below and handle the password separately.";
    }

    public function dismissCredentials()
    {
        $this->provisionedCredentials = null;
    }

    public function openEditVendorModal(string $tenantId)
    {
        $tenant = Tenant::findOrFail($tenantId);
        $this->editingVendorId = $tenant->id;
        $this->editVendorName = $tenant->name;
        $this->editVendorCity = $tenant->city ?? 'Lahore';
        $this->editVendorAddress = $tenant->address ?? '';
        $this->editVendorPhone = $tenant->phone ?? '';
        $this->editVendorEmail = $tenant->email ?? '';
        $this->editVendorPlanId = $tenant->subscription_plan_id;
        $this->editVendorExpiresAt = $tenant->subscription_expires_at ? $tenant->subscription_expires_at->format('Y-m-d') : '';
        $this->showEditVendorModal = true;
    }

    public function closeEditVendorModal()
    {
        $this->showEditVendorModal = false;
        $this->editingVendorId = null;
    }

    public function updateVendor()
    {
        $this->validate([
            'editVendorName' => 'required|string|min:3|max:120',
            'editVendorEmail' => 'required|email',
            'editVendorPhone' => 'required|string|min:8|max:30',
            'editVendorPlanId' => 'nullable|exists:subscription_plans,id',
            'editVendorExpiresAt' => 'nullable|date',
        ]);

        $tenant = Tenant::findOrFail($this->editingVendorId);
        $planId = $this->billingEnabled() ? $this->editVendorPlanId : $tenant->subscription_plan_id;
        $tenant->update([
            'name' => $this->editVendorName,
            'city' => $this->editVendorCity,
            'address' => $this->editVendorAddress,
            'phone' => $this->editVendorPhone,
            'email' => $this->editVendorEmail,
            'subscription_plan_id' => $planId,
            'subscription_expires_at' => $this->editVendorExpiresAt ? Carbon::parse($this->editVendorExpiresAt) : $tenant->subscription_expires_at,
        ]);

        AuditLog::log('VENDOR_UPDATED', "Super Admin updated details for [{$tenant->name}].", $tenant->id, 'Tenant', $tenant->id);

        $this->showEditVendorModal = false;
        $this->feedbackMessage = "Vendor [{$tenant->name}] updated successfully.";
    }

    public function deleteVendor(string $tenantId)
    {
        $result = DB::transaction(function () use ($tenantId): array {
            // BookingService and ServiceBookingService lock the tenant before
            // creating reservations. Use the same lock so no new business or
            // payment history can appear between the audit check and archive.
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $name = $tenant->name;

            $hasHistory = $tenant->bookings()->exists()
                || Payment::where('tenant_id', $tenantId)->exists()
                || ServiceBooking::where('tenant_id', $tenantId)->exists()
                || SubscriptionPayment::where('tenant_id', $tenantId)->exists()
                || VendorWallet::where('tenant_id', $tenantId)->exists()
                || AuditLog::where('tenant_id', $tenantId)->exists();

            if (! $hasHistory) {
                // Keep the tenant and user records as an archive; never hard-delete
                // account data even when the business has no financial history.
                $tenant->halls()->update(['is_active' => false]);
                $tenant->users()->update(['status' => 'INACTIVE']);
            }

            $tenant->update([
                'is_active' => false,
                'verification_status' => 'SUSPENDED',
                'subscription_status' => 'SUSPENDED',
            ]);

            AuditLog::log(
                $hasHistory ? 'VENDOR_SUSPENDED' : 'VENDOR_ARCHIVED',
                $hasHistory
                    ? "Vendor [{$name}] has booking/payment/audit history; suspended instead of deleted to preserve records."
                    : "Super Admin archived vendor [{$name}] (no financial history).",
                null,
                'Tenant',
                $tenantId
            );

            return ['name' => $name, 'has_history' => $hasHistory];
        });

        $this->feedbackMessage = $result['has_history']
            ? "Vendor [{$result['name']}] has financial or audit history. To protect contracts and payment records, the vendor was deactivated and suspended instead of permanently deleted."
            : "Vendor [{$result['name']}] has been archived and deactivated.";
    }

    public function approveVendor(string $tenantId)
    {
        $tenant = Tenant::findOrFail($tenantId);

        // KYC approval must never reverse an account suspension or subscription
        // expiry. Billing/reactivation is a separate, explicit admin workflow.
        $tenant->update(['verification_status' => 'APPROVED']);

        if ($tenant->canAcceptBookings()) {
            $tenant->venues()->update(['is_active' => true]);
            $tenant->halls()->update(['is_active' => true]);
        }

        AuditLog::log('VENDOR_APPROVED', "Super Admin approved vendor [{$tenant->name}] for KYC.", $tenant->id, 'Tenant', $tenant->id);
        $this->feedbackMessage = match (true) {
            ! $tenant->canAcceptBookings() => "Vendor [{$tenant->name}] has passed KYC, but subscription or account restrictions still prevent public activation.",
            ! $tenant->marketplace_visible => "Vendor [{$tenant->name}] has passed KYC. Marketplace directory opt-in is still off.",
            default => "Vendor [{$tenant->name}] has passed KYC. Marketplace directory opt-in is already on.",
        };
    }

    public function approveTenant(string $tenantId)
    {
        $this->approveVendor($tenantId);
    }

    public function publishVendorListing(string $tenantId, string $consentId): void
    {
        $this->ensureSuperAdmin();
        $this->feedbackMessage = null;
        $this->resetErrorBag('listing');
        app(MarketplaceListingService::class)->publish(Auth::user(), $tenantId, $consentId);
        $this->feedbackMessage = 'Vendor directory listing published.';
    }

    public function removeVendorListing(string $tenantId): void
    {
        $this->ensureSuperAdmin();
        $this->feedbackMessage = null;
        $this->resetErrorBag('listing');
        app(MarketplaceListingService::class)->unpublish(Auth::user(), $tenantId);
        $this->feedbackMessage = 'Vendor listing or request removed. A new owner request is needed to publish.';
    }

    public function suspendVendor(string $tenantId)
    {
        $tenant = Tenant::findOrFail($tenantId);
        $tenant->update([
            'verification_status' => 'SUSPENDED',
            'is_active' => false,
        ]);
        // SubscriptionService::isLocked() recognises SUSPENDED, so make the
        // lock state explicit instead of relying only on is_active.
        $tenant->forceFill(['subscription_status' => 'SUSPENDED'])->save();

        AuditLog::log('VENDOR_SUSPENDED', "Super Admin suspended vendor [{$tenant->name}].", $tenant->id, 'Tenant', $tenant->id);
        $this->feedbackMessage = "Vendor [{$tenant->name}] has been suspended.";
    }

    public function suspendTenant(string $tenantId)
    {
        $this->suspendVendor($tenantId);
    }

    public function toggleTenantStatus(string $tenantId)
    {
        $tenant = Tenant::findOrFail($tenantId);
        $tenant->update([
            'is_active' => ! $tenant->is_active,
        ]);

        AuditLog::log('VENDOR_TOGGLED', "Toggled active status of vendor [{$tenant->name}] to ".($tenant->is_active ? 'Active' : 'Inactive'), $tenant->id, 'Tenant', $tenant->id);
        $this->feedbackMessage = "Tenant [{$tenant->name}] status toggled to ".($tenant->is_active ? 'Active' : 'Inactive').'.';
    }

    public function assignPlanToTenant(string $tenantId, int $planId)
    {
        if ($this->billingBlocked()) {
            return;
        }

        $tenant = Tenant::findOrFail($tenantId);
        $plan = SubscriptionPlan::findOrFail($planId);

        $tenant->update([
            'subscription_plan_id' => $plan->id,
            'subscription_status' => 'ACTIVE',
            'subscription_starts_at' => Carbon::now(),
            'subscription_expires_at' => Carbon::now()->addYear(),
        ]);

        AuditLog::log('PLAN_ASSIGNED', "Super Admin assigned SaaS plan [{$plan->name}] to vendor [{$tenant->name}].", $tenant->id, 'Tenant', $tenant->id);
        $this->feedbackMessage = "Vendor [{$tenant->name}] upgraded to [{$plan->name}] plan.";
    }

    // ==========================================
    // 2. SAAS SUBSCRIPTION PLANS CRUD
    // ==========================================
    public function openCreatePlanModal()
    {
        if (! $this->billingEnabled()) {
            $this->feedbackMessage = 'SaaS billing is disabled during the free launch period — every hall ships at no charge.';

            return;
        }

        $this->isEditingPlan = false;
        $this->editingPlanId = null;
        $this->planName = '';
        $this->planSlug = '';
        $this->planDescription = '';
        $this->planPriceWeekly = 5000;
        $this->planPriceMonthly = 15000;
        $this->planPriceYearly = 150000;
        $this->planMaxHalls = 1;
        $this->planMaxStaff = 3;
        $this->planMaxEmployees = -1;
        $this->planMaxHallMedia = -1;
        $this->planMaxBookings = 20;
        $this->planCommissionRate = null;
        $this->planMaxBranches = 1;
        $this->planMaxPortfolioItems = 50;
        $this->planSupportLevel = 'community';
        $this->planHasKot = true;
        $this->planHasWhatsapp = false;
        $this->planHasCustomDomain = false;
        $this->planHasAccounting = true;
        $this->showPlanModal = true;
    }

    public function openEditPlanModal(int $planId)
    {
        if ($this->billingBlocked()) {
            return;
        }

        $plan = SubscriptionPlan::findOrFail($planId);
        $this->isEditingPlan = true;
        $this->editingPlanId = $plan->id;
        $this->planName = $plan->name;
        $this->planSlug = $plan->slug;
        $this->planDescription = $plan->description ?? '';
        $this->planPriceWeekly = (float) ($plan->price_weekly ?? 5000);
        $this->planPriceMonthly = (float) $plan->price_monthly;
        $this->planPriceYearly = (float) $plan->price_yearly;
        $this->planMaxHalls = $plan->max_halls;
        $this->planMaxStaff = $plan->max_staff;
        $this->planMaxEmployees = (int) ($plan->max_employees ?? -1);
        $this->planMaxHallMedia = (int) ($plan->max_hall_media ?? -1);
        $this->planMaxBookings = $plan->max_monthly_bookings;
        $this->planCommissionRate = $plan->commission_rate !== null ? (float) $plan->commission_rate : null;
        $this->planMaxBranches = $plan->max_branches ?? 1;
        $this->planMaxPortfolioItems = $plan->max_portfolio_items ?? 50;
        $this->planSupportLevel = $plan->support_level ?? 'community';
        $this->planHasKot = (bool) $plan->has_kitchen_kot;
        $this->planHasWhatsapp = (bool) $plan->has_whatsapp_automation;
        $this->planHasCustomDomain = (bool) $plan->has_custom_domain;
        $this->planHasAccounting = (bool) $plan->has_accounting_reports;
        $this->showPlanModal = true;
    }

    public function closePlanModal()
    {
        $this->showPlanModal = false;
        $this->editingPlanId = null;
    }

    public function savePlan()
    {
        if ($this->billingBlocked()) {
            return;
        }

        $this->validate([
            'planName' => 'required|string|min:3|max:100',
            'planPriceWeekly' => 'required|numeric|min:0',
            'planPriceMonthly' => 'required|numeric|min:0',
            'planPriceYearly' => 'required|numeric|min:0',
            'planMaxHalls' => 'required|integer|min:-1|max:999',
            'planMaxStaff' => 'required|integer|min:-1|max:9999',
            'planMaxEmployees' => 'required|integer|min:-1|max:99999',
            'planMaxHallMedia' => 'required|integer|min:-1|max:100000',
            'planMaxBookings' => 'required|integer|min:-1|max:99999',
            'planCommissionRate' => 'nullable|numeric|min:0|max:95',
            'planMaxBranches' => 'required|integer|min:-1|max:999',
            'planMaxPortfolioItems' => 'required|integer|min:-1|max:100000',
            'planSupportLevel' => 'required|string|max:50',
        ]);

        $slug = Str::slug($this->planSlug ?: $this->planName);

        $slugQuery = SubscriptionPlan::where('slug', $slug);
        if ($this->isEditingPlan && $this->editingPlanId) {
            $slugQuery->where('id', '!=', $this->editingPlanId);
        }
        if ($slugQuery->exists()) {
            $this->addError('planName', 'Another subscription plan already uses this name/slug.');

            return;
        }

        if ($this->isEditingPlan && $this->editingPlanId) {
            $plan = SubscriptionPlan::findOrFail($this->editingPlanId);
            $plan->update([
                'name' => $this->planName,
                'slug' => $slug,
                'description' => $this->planDescription,
                'price_weekly' => $this->planPriceWeekly,
                'price_monthly' => $this->planPriceMonthly,
                'price_yearly' => $this->planPriceYearly,
                'max_halls' => $this->planMaxHalls,
                'max_staff' => $this->planMaxStaff,
                'max_employees' => $this->planMaxEmployees,
                'max_hall_media' => $this->planMaxHallMedia,
                'max_monthly_bookings' => $this->planMaxBookings,
                'commission_rate' => $this->planCommissionRate !== null && $this->planCommissionRate !== '' ? round((float) $this->planCommissionRate, 2) : null,
                'max_branches' => (int) $this->planMaxBranches,
                'max_portfolio_items' => (int) $this->planMaxPortfolioItems,
                'support_level' => $this->planSupportLevel ?: 'community',
                'has_kitchen_kot' => $this->planHasKot,
                'has_whatsapp_automation' => $this->planHasWhatsapp,
                'has_custom_domain' => $this->planHasCustomDomain,
                'has_accounting_reports' => $this->planHasAccounting,
            ]);
            AuditLog::log('PLAN_UPDATED', "Super Admin updated SaaS plan [{$plan->name}].", null, 'SubscriptionPlan', (string) $plan->id);
            $this->feedbackMessage = "Subscription Plan [{$plan->name}] updated successfully.";
        } else {
            $plan = SubscriptionPlan::create([
                'name' => $this->planName,
                'slug' => $slug,
                'description' => $this->planDescription,
                'price_weekly' => $this->planPriceWeekly,
                'price_monthly' => $this->planPriceMonthly,
                'price_yearly' => $this->planPriceYearly,
                'max_halls' => $this->planMaxHalls,
                'max_staff' => $this->planMaxStaff,
                'max_employees' => $this->planMaxEmployees,
                'max_hall_media' => $this->planMaxHallMedia,
                'max_monthly_bookings' => $this->planMaxBookings,
                'commission_rate' => $this->planCommissionRate !== null && $this->planCommissionRate !== '' ? round((float) $this->planCommissionRate, 2) : null,
                'max_branches' => (int) $this->planMaxBranches,
                'max_portfolio_items' => (int) $this->planMaxPortfolioItems,
                'support_level' => $this->planSupportLevel ?: 'community',
                'has_kitchen_kot' => $this->planHasKot,
                'has_whatsapp_automation' => $this->planHasWhatsapp,
                'has_custom_domain' => $this->planHasCustomDomain,
                'has_accounting_reports' => $this->planHasAccounting,
                'is_active' => true,
            ]);
            AuditLog::log('PLAN_CREATED', "Super Admin created SaaS plan [{$plan->name}].", null, 'SubscriptionPlan', (string) $plan->id);
            $this->feedbackMessage = "New SaaS Plan [{$plan->name}] created successfully.";
        }

        $this->showPlanModal = false;
    }

    public function deletePlan(int $planId)
    {
        if ($this->billingBlocked()) {
            return;
        }

        $plan = SubscriptionPlan::withCount('tenants')->findOrFail($planId);
        if ($plan->tenants_count > 0) {
            $this->errorMessage = "Cannot delete plan [{$plan->name}] because {$plan->tenants_count} vendors are subscribed to it.";

            return;
        }

        $name = $plan->name;
        $planId = $plan->id;
        $plan->delete();
        AuditLog::log('PLAN_DELETED', "Super Admin deleted SaaS plan [{$name}].", null, 'SubscriptionPlan', (string) $planId);
        $this->feedbackMessage = "Plan [{$name}] deleted successfully.";
    }

    // ==========================================
    // 3. PLATFORM HALLS CRUD
    // ==========================================
    public function openEditHallModal(string $hallId)
    {
        $hall = Hall::with('venue')->findOrFail($hallId);
        $this->editingHallId = $hall->id;
        $this->editHallName = $hall->name;
        $this->editHallCity = $hall->venue->city ?? 'Lahore';
        $this->editHallMinCapacity = $hall->min_capacity;
        $this->editHallMaxCapacity = $hall->max_capacity;
        $this->editHallBaseRent = (float) $hall->base_rent;
        $this->editHallIsActive = (bool) $hall->is_active;
        $this->showEditHallModal = true;
    }

    public function closeEditHallModal()
    {
        $this->showEditHallModal = false;
        $this->editingHallId = null;
    }

    public function updateHall()
    {
        $this->validate([
            'editHallName' => 'required|string|min:3|max:120',
            'editHallMinCapacity' => 'required|integer|min:10',
            'editHallMaxCapacity' => 'required|integer|min:20|gte:editHallMinCapacity',
            'editHallBaseRent' => 'required|numeric|min:5000',
        ]);

        $hall = Hall::findOrFail($this->editingHallId);
        $hall->update([
            'name' => $this->editHallName,
            'min_capacity' => $this->editHallMinCapacity,
            'max_capacity' => $this->editHallMaxCapacity,
            'base_rent' => $this->editHallBaseRent,
            'is_active' => $this->editHallIsActive,
        ]);

        AuditLog::log(
            'HALL_UPDATED',
            "Super Admin updated hall [{$hall->name}].",
            $hall->tenant_id,
            'Hall',
            $hall->id
        );

        $this->showEditHallModal = false;
        $this->feedbackMessage = "Hall [{$hall->name}] updated successfully.";
    }

    public function deleteHall(string $hallId)
    {
        // Lock the hall row so a concurrent reservation cannot be inserted
        // between the history check and deletion.
        $result = DB::transaction(function () use ($hallId): array {
            $hall = Hall::query()->whereKey($hallId)->lockForUpdate()->firstOrFail();
            $hall->loadCount(['bookings', 'inquiries', 'floorPlans', 'hallViews', 'hallWishlists', 'reviews']);

            if (
                $hall->bookings_count > 0
                || $hall->inquiries_count > 0
                || $hall->floor_plans_count > 0
                || $hall->hall_views_count > 0
                || $hall->hall_wishlists_count > 0
                || $hall->reviews_count > 0
            ) {
                return ['error' => "Hall [{$hall->name}] has booking or marketplace history. Keep the hall record and disable its visibility instead of deleting historical records."];
            }

            $name = $hall->name;
            $tenantId = $hall->tenant_id;
            $hall->delete();

            AuditLog::log('HALL_DELETED', "Super Admin deleted hall [{$name}].", $tenantId, 'Hall', $hallId);

            return ['name' => $name];
        });

        if (isset($result['error'])) {
            $this->errorMessage = $result['error'];

            return;
        }

        $this->feedbackMessage = "Hall [{$result['name']}] deleted successfully.";
    }

    public function toggleHallStatus(string $hallId)
    {
        $hall = Hall::findOrFail($hallId);
        $hall->update([
            'is_active' => ! $hall->is_active,
        ]);

        AuditLog::log(
            'HALL_STATUS_TOGGLED',
            "Super Admin changed hall [{$hall->name}] visibility to ".($hall->is_active ? 'PUBLISHED' : 'HIDDEN').'.',
            $hall->tenant_id,
            'Hall',
            $hall->id
        );

        $this->feedbackMessage = "Hall [{$hall->name}] status changed to ".($hall->is_active ? 'Published' : 'Hidden').'.';
    }

    // ==========================================
    // 4. SUBSCRIPTION PAYMENTS CRUD
    // ==========================================
    public function approveSubscriptionPayment(string $paymentId)
    {
        if ($this->billingBlocked()) {
            return;
        }

        // Subscription activation is manual/offline. It must be atomic and
        // locked so two concurrent approvals cannot extend the same tenant
        // twice or apply a payment that was already processed.
        $result = DB::transaction(function () use ($paymentId): array {
            $payment = SubscriptionPayment::with(['tenant', 'plan'])
                ->lockForUpdate()
                ->findOrFail($paymentId);

            // Concurrent or repeated approval replays cannot extend a period
            // or create another plan change; already-approved/rejected is final.
            if ($payment->status !== 'PENDING') {
                return ['error' => 'This subscription payment has already been processed.'];
            }

            $tenant = Tenant::whereKey($payment->tenant_id)->lockForUpdate()->firstOrFail();

            $previousExpiresAt = $tenant->subscription_expires_at?->copy();
            $currentExpiry = ($tenant->subscription_expires_at && $tenant->subscription_expires_at->isFuture())
                ? $tenant->subscription_expires_at->copy()
                : Carbon::now();

            $newExpiry = match (strtoupper($payment->billing_cycle)) {
                'WEEKLY' => $currentExpiry->copy()->addDays(7),
                'YEARLY' => $currentExpiry->copy()->addMonths(12),
                default => $currentExpiry->copy()->addMonths(1),
            };

            $fromPlan = $tenant->subscription_plan_id ? SubscriptionPlan::query()->find($tenant->subscription_plan_id) : null;
            $fromPlanName = $tenant->subscription_plan;
            $fromBillingCycle = $tenant->billing_cycle;
            $fromStatus = $tenant->subscription_status;

            // Opt-in proration only. Disabled by default: no credit is computed
            // or persisted, so the legacy approval money math is untouched.
            $proration = app(SubscriptionProrationService::class);
            if ($proration->isEnabled()) {
                $proration->creditForChange(
                    $fromPlan,
                    $fromBillingCycle,
                    $tenant->subscription_starts_at?->copy(),
                    $previousExpiresAt,
                    $currentExpiry,
                    $newExpiry,
                    (string) $payment->id,
                    (string) $tenant->id
                );
            }

            $tenant->update([
                'subscription_plan_id' => $payment->subscription_plan_id,
                'subscription_plan' => $payment->plan?->name,
                'billing_cycle' => strtoupper($payment->billing_cycle),
                'subscription_status' => 'ACTIVE',
                'subscription_starts_at' => $currentExpiry,
                'subscription_expires_at' => $newExpiry,
                'is_active' => true,
            ]);

            $approvedAt = Carbon::now();
            $payment->update([
                'status' => 'APPROVED',
                'lifecycle_state' => 'PLAN_CHANGE_APPLIED',
                'approved_by_user_id' => Auth::id(),
                'approved_at' => $approvedAt,
                'applied_at' => $approvedAt,
                'effective_at' => $currentExpiry,
                'approved_effective_at' => $currentExpiry,
                'requested_effective_at' => $payment->requested_effective_at ?? $currentExpiry,
            ]);

            $lifecycle = app(SubscriptionLifecycleService::class);
            $changeType = strtoupper((string) ($payment->change_type ?? 'RENEWAL'));
            $specificApprovalEvent = match ($changeType) {
                'UPGRADE' => 'UPGRADE_APPROVED',
                'DOWNGRADE' => 'DOWNGRADE_APPROVED',
                default => 'RENEWAL_APPROVED',
            };

            $common = [
                'fromPlan' => $fromPlan,
                'toPlan' => $payment->plan,
                'fromBillingCycle' => $fromBillingCycle,
                'toBillingCycle' => strtoupper($payment->billing_cycle),
                'fromStatus' => $fromStatus,
                'toStatus' => 'ACTIVE',
                'previousExpiresAt' => $previousExpiresAt,
                'newExpiresAt' => $newExpiry,
                'effectiveAt' => $currentExpiry,
                'actorUserId' => Auth::id() ? (int) Auth::id() : null,
            ];

            $lifecycle->record($tenant, 'PAYMENT_APPROVED', $payment, ...$common, metadata: ['approved_at' => $approvedAt->toIso8601String()]);
            $lifecycle->record($tenant, $specificApprovalEvent, $payment, ...$common);
            $lifecycle->record($tenant, 'PLAN_CHANGE_APPLIED', $payment, ...$common, metadata: ['from_plan_name' => $fromPlanName]);

            AuditLog::log(
                'SUBSCRIPTION_PAYMENT_APPROVED',
                'Approved subscription payment of PKR '.number_format($payment->amount)." for vendor [{$tenant->name}]. Extended to {$newExpiry->format('d M Y')}.",
                $tenant->id,
                'SubscriptionPayment',
                $payment->id
            );

            return ['tenant_id' => (string) $tenant->id, 'name' => $tenant->name, 'expiry' => $newExpiry];
        });

        if (isset($result['error'])) {
            $this->errorMessage = $result['error'];

            return;
        }

        app(NotificationService::class)->sendToTenantStaff(
            $result['tenant_id'],
            'SUBSCRIPTION_APPROVED',
            'Subscription payment approved',
            'Your subscription is active until '.$result['expiry']->format('d M Y').'.',
            ['payment_id' => $paymentId]
        );

        $this->feedbackMessage = "Subscription payment approved. [{$result['name']}] renewed until ".$result['expiry']->format('d M Y').'.';
    }

    public function rejectSubscriptionPayment(string $paymentId)
    {
        if ($this->billingBlocked()) {
            return;
        }

        $changed = DB::transaction(function () use ($paymentId): bool {
            $payment = SubscriptionPayment::with('tenant')->lockForUpdate()->findOrFail($paymentId);

            if ($payment->status !== 'PENDING') {
                return false;
            }

            $rejectedAt = Carbon::now();
            $payment->update([
                'status' => 'REJECTED',
                'lifecycle_state' => 'PAYMENT_REJECTED',
                'approved_by_user_id' => Auth::id(),
                'approved_at' => null,
                'rejected_at' => $rejectedAt,
            ]);

            app(SubscriptionLifecycleService::class)->record(
                $payment->tenant,
                'PAYMENT_REJECTED',
                $payment,
                toPlan: $payment->plan,
                fromPlan: $payment->previousPlan,
                toBillingCycle: $payment->billing_cycle,
                fromStatus: $payment->tenant->subscription_status,
                toStatus: $payment->tenant->subscription_status,
                effectiveAt: $payment->requested_effective_at,
                actorUserId: Auth::id() ? (int) Auth::id() : null,
                metadata: ['rejected_at' => $rejectedAt->toIso8601String()],
            );

            $changeRejectionEvent = match (strtoupper((string) ($payment->change_type ?? 'RENEWAL'))) {
                'UPGRADE' => 'UPGRADE_REJECTED',
                'DOWNGRADE' => 'DOWNGRADE_REJECTED',
                default => 'RENEWAL_REJECTED',
            };
            app(SubscriptionLifecycleService::class)->record($payment->tenant, $changeRejectionEvent, $payment, toPlan: $payment->plan, effectiveAt: $payment->requested_effective_at, actorUserId: Auth::id() ? (int) Auth::id() : null);

            AuditLog::log(
                'SUBSCRIPTION_PAYMENT_REJECTED',
                'Rejected subscription payment of PKR '.number_format($payment->amount)." for vendor [{$payment->tenant->name}].",
                $payment->tenant_id,
                'SubscriptionPayment',
                $payment->id
            );

            return true;
        });

        if (! $changed) {
            $this->errorMessage = 'This subscription payment has already been processed.';

            return;
        }

        $this->feedbackMessage = 'Subscription payment marked as REJECTED.';
    }

    // ==========================================
    // 5. BOOKINGS STATUS MANAGEMENT
    // ==========================================
    public function updateBookingStatus(string $bookingId, string $status)
    {
        $status = strtoupper($status);
        if (! in_array($status, ['INQUIRY', 'HOLD', 'CONFIRMED', 'COMPLETED', 'CANCELLED'], true)) {
            $this->errorMessage = 'Invalid booking status supplied.';

            return;
        }

        $booking = Booking::findOrFail($bookingId);
        $previousStatus = $booking->status;

        try {
            $booking = app(BookingService::class)->transitionStatus($booking, $status);
        } catch (SlotAlreadyBookedException|\InvalidArgumentException $exception) {
            $this->errorMessage = $exception->getMessage();

            return;
        }

        AuditLog::log(
            'BOOKING_STATUS_UPDATED',
            "Super Admin changed booking [{$booking->booking_reference}] status from {$previousStatus} to {$status}.",
            $booking->tenant_id,
            'Booking',
            $booking->id
        );

        $this->feedbackMessage = "Booking [{$booking->booking_reference}] updated to {$status}.";
    }

    public function deleteBooking(string $bookingId)
    {
        // PaymentService locks this same booking row before writing a receipt.
        // Sharing the lock closes the check-then-delete race with new payments.
        $result = DB::transaction(function () use ($bookingId): array {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            $booking->loadCount(['payments', 'rsvps', 'floorPlan', 'kitchenKot', 'utilityLog']);

            $hasOperationalHistory = $booking->payments_count > 0
                || $booking->rsvps_count > 0
                || $booking->floor_plan_count > 0
                || $booking->kitchen_kot_count > 0
                || $booking->utility_log_count > 0;

            if ($hasOperationalHistory || ! in_array($booking->status, ['INQUIRY', 'CANCELLED'], true)) {
                return ['error' => "Booking [{$booking->booking_reference}] cannot be deleted because it contains financial or operational history. Change its status through the booking workflow instead."];
            }

            $reference = $booking->booking_reference;
            $tenantId = $booking->tenant_id;
            $status = $booking->status;

            AuditLog::log('BOOKING_DELETED', "Super Admin deleted unfinancialized {$status} booking [{$reference}].", $tenantId, 'Booking', $bookingId);
            $booking->delete();

            return ['reference' => $reference];
        });

        if (isset($result['error'])) {
            $this->errorMessage = $result['error'];

            return;
        }

        $this->feedbackMessage = "Unfinancialized booking [{$result['reference']}] deleted.";
    }

    // ==========================================
    // 6. USER DIRECTORY & ACCESS CONTROL
    // ==========================================
    public function toggleUserStatus(int $userId): void
    {
        $user = User::findOrFail($userId);
        if ($user->id === Auth::id()) {
            $this->errorMessage = 'You cannot suspend your own Super Admin account.';

            return;
        }

        $newStatus = ($user->status === 'SUSPENDED') ? 'ACTIVE' : 'SUSPENDED';
        $user->update(['status' => $newStatus]);

        AuditLog::log(
            'USER_STATUS_TOGGLED',
            "Super Admin changed status of user [{$user->name}] ({$user->email}) to {$newStatus}.",
            $user->tenant_id,
            'User',
            (string) $user->id
        );

        $this->feedbackMessage = "User [{$user->name}] status changed to {$newStatus}.";
    }

    public function resetUserPassword(int $userId, string $password, string $confirmation): void
    {
        $this->ensureSuperAdmin();
        $this->feedbackMessage = null;
        $this->errorMessage = null;
        $user = User::findOrFail($userId);

        if ((int) $user->id === (int) Auth::id()) {
            $this->errorMessage = 'Use your own account security settings to change your password.';

            return;
        }

        if (strlen($password) < 12 || strlen($password) > 72 || $password !== $confirmation) {
            $this->errorMessage = 'Enter matching passwords between 12 and 72 bytes.';

            return;
        }

        DB::transaction(function () use ($user, $password) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();

            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            if (config('session.driver') === 'database' && ! config('session.connection')) {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }

            AuditLog::log(
                'USER_PASSWORD_RESET',
                "Super Admin reset password for user [{$user->name}] ({$user->email}).",
                $user->tenant_id,
                'User',
                (string) $user->id
            );
        });

        $this->feedbackMessage = "Password for user [{$user->name}] was reset. The new password is not displayed.";
    }

    public function render()
    {
        $billingEnabled = $this->billingEnabled();
        $metrics = PlatformMetrics::snapshot();

        if (! $billingEnabled) {
            // Billing data is withheld while the launch promotion is active.
            $metrics['totalPlans'] = 0;
            $metrics['totalSubscriptionPayments'] = 0;
            $metrics['pendingSubscriptionPaymentsCount'] = 0;
            $metrics['totalSubscription'] = 0;
        }

        // User Directory query with filters
        $usersQuery = User::with('tenant');
        if (! empty($this->userSearch)) {
            $search = '%'.trim($this->userSearch).'%';
            $usersQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', $search)
                    ->orWhere('email', 'like', $search)
                    ->orWhere('phone', 'like', $search);
            });
        }
        if ($this->userRoleFilter !== 'ALL') {
            $usersQuery->where('role', $this->userRoleFilter);
        }
        if ($this->userStatusFilter !== 'ALL') {
            $usersQuery->where('status', $this->userStatusFilter);
        }
        $users = $usersQuery->latest()->take(100)->get();

        $topHallsByViews = Hall::with(['venue', 'tenant'])
            ->withCount('hallViews as total_views')
            ->orderByDesc('total_views')
            ->take(10)
            ->get();

        $topHallsByWishlists = Hall::with(['venue', 'tenant'])
            ->withCount('hallWishlists as total_wishlists')
            ->orderByDesc('total_wishlists')
            ->take(10)
            ->get();

        $recentVisits = PageVisit::with('user')
            ->latest()
            ->take(20)
            ->get();

        $tenants = Tenant::with(['subscriptionPlan'])->withCount(['halls', 'bookings', 'users'])->latest()->take(200)->get();
        $plans = $billingEnabled ? SubscriptionPlan::withCount('tenants')->get() : collect();
        $subscriptionPayments = $billingEnabled
            ? SubscriptionPayment::with(['tenant', 'plan'])->latest()->take(200)->get()
            : collect();
        $halls = Hall::with(['venue', 'tenant'])->latest()->take(200)->get();
        $recentBookings = Booking::with(['hall.venue', 'tenant'])->latest()->take(30)->get();
        $auditLogs = AuditLog::with(['tenant', 'user'])->latest()->take(30)->get();

        // Platform Tasks & Action Items
        $platformTasks = PlatformTask::with('creator')->latest()->take(200)->get();
        $contactInquiries = $this->activeTab === 'tasks'
            ? ContactInquiry::query()
                ->when($this->inquiryStatusFilter !== 'ALL', fn ($query) => $query->where('status', in_array($this->inquiryStatusFilter, ContactInquiry::STATUSES, true) ? $this->inquiryStatusFilter : 'NEW'))
                ->oldest()->orderBy('id')->paginate(15, ['*'], 'inquiryPage')
            : null;
        $analytics = app(PlatformAnalyticsService::class);

        return view('livewire.admin-dashboard', array_merge($metrics, [
            'users' => $users,
            'topHallsByViews' => $topHallsByViews,
            'topHallsByWishlists' => $topHallsByWishlists,
            'recentVisits' => $recentVisits,
            'tenants' => $tenants,
            'plans' => $plans,
            'subscriptionPayments' => $subscriptionPayments,
            'halls' => $halls,
            'recentBookings' => $recentBookings,
            'auditLogs' => $auditLogs,
            'platformTasks' => $platformTasks,
            'contactInquiries' => $contactInquiries,
            'billingEnabled' => $this->billingEnabled(),
            'platformRevenue' => app(PlatformRevenueService::class)->summary(),
            'platformRevenueMonthly' => app(PlatformRevenueService::class)->monthlySeries(12),
            'platformRevenueByCategory' => app(PlatformRevenueService::class)->commissionByCategory(),
            'platformRevenueByPlan' => app(PlatformRevenueService::class)->subscriptionByPlan(),
            'newContactInquiriesCount' => ContactInquiry::where('status', 'NEW')->count(),
            'unlinkedNewInquiriesCount' => $this->activeTab === 'tasks'
                ? ContactInquiry::where('status', 'NEW')->whereDoesntHave('followupTask')->count()
                : null,
            'adminChartData' => $analytics->chartData($this->chartTimeframe, $this->chartMetric),
            'adminWaveData' => $analytics->waveData($this->chartTimeframe),
            'adminMiniCalendar' => $analytics->miniCalendar(),
        ]));
    }
}
