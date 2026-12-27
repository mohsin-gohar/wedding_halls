<?php

use App\Models\ContactInquiry;
use App\Models\ServiceBooking;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VendorCategory;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$refuse = static function (): never {
    fwrite(STDERR, "Browser auth fixtures require an isolated, local browser test database.\n");
    exit(1);
};
if (! $app->environment('local', 'testing')) {
    $refuse();
}

$database = DB::connection()->getConfig();
$sqlitePath = ($database['driver'] ?? null) === 'sqlite' ? realpath($database['database']) : false;
$localSqlite = is_string($sqlitePath)
    && str_starts_with($sqlitePath, realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR)
    && preg_match('/[-_]browser\.sqlite$/D', $sqlitePath) === 1;
$localMysql = ($database['driver'] ?? null) === 'mysql'
    && in_array($database['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true)
    && ($database['database'] ?? null) === 'riwaj_grand_browser';

if (! ($localMysql || $localSqlite)) {
    $refuse();
}

if (($argv[1] ?? null) === '--contact-recovery') {
    $email = 'browser-contact-recovery-'.Str::lower(Str::random(12)).'@example.test';
    $inquiry = ContactInquiry::create([
        'name' => 'Browser Recovery Fixture',
        'email' => $email,
        'phone' => '03000000003',
        'city' => 'Lahore',
        'message' => 'Synthetic browser follow-up recovery test only.',
        'status' => 'NEW',
    ]);

    echo json_encode(['id' => $inquiry->id, 'email' => $email], JSON_THROW_ON_ERROR);
    exit;
}

if (($argv[1] ?? null) === '--contact-recovery-status') {
    $inquiry = ContactInquiry::whereKey($argv[2] ?? '')
        ->where('email', 'like', 'browser-contact-recovery-%@example.test')
        ->firstOrFail();

    echo json_encode(['tasks' => $inquiry->followupTask()->count()], JSON_THROW_ON_ERROR);
    exit;
}

if (($argv[1] ?? null) === '--quote-lifecycle') {
    $fixture = DB::transaction(function (): array {
        $slug = 'browser-quote-'.Str::lower(Str::random(12));
        $category = VendorCategory::where('slug', 'catering')->firstOrFail();
        $tenant = Tenant::create([
            'name' => 'Browser Quote Caterer', 'slug' => $slug, 'business_type' => 'vendor',
            'vendor_category_id' => $category->id, 'city' => 'Lahore',
            'verification_status' => 'APPROVED', 'is_active' => true, 'marketplace_visible' => true,
            'subscription_status' => 'ACTIVE', 'subscription_expires_at' => now()->addMonth(),
        ]);
        $fixtures = ['slug' => $slug, 'date' => today()->addDays(14)->toDateString()];
        foreach ([
            'vendor' => ['role' => 'ROLE_TENANT_OWNER', 'tenant_id' => $tenant->id],
            'customer' => ['role' => 'ROLE_CUSTOMER', 'tenant_id' => null],
        ] as $persona => $attributes) {
            $email = $slug.'-'.$persona.'@example.test';
            $password = Str::random(48);
            $user = User::factory()->create($attributes + [
                'name' => 'Browser Quote '.ucfirst($persona), 'status' => 'ACTIVE',
                'email' => $email, 'password' => Hash::make($password),
                'email_notifications_enabled' => false, 'sms_notifications_enabled' => false,
            ]);
            $user->assignRole($attributes['role']);
            $fixtures[$persona] = ['email' => $email, 'password' => $password];
        }

        return $fixtures;
    });

    echo json_encode($fixture, JSON_THROW_ON_ERROR);
    exit;
}

if (($argv[1] ?? null) === '--listing') {
    $fixture = DB::transaction(function (): array {
        $slug = 'browser-listing-'.Str::lower(Str::random(12));
        $tenant = Tenant::create([
            'name' => 'Browser Listing '.Str::upper(substr($slug, -6)),
            'slug' => $slug, 'business_type' => 'vendor', 'verification_status' => 'APPROVED',
            'is_active' => true, 'marketplace_visible' => false, 'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addMonth(),
        ]);
        $fixtures = ['slug' => $slug, 'name' => $tenant->name];
        foreach ([
            'owner' => ['role' => 'ROLE_TENANT_OWNER', 'tenant_id' => $tenant->id],
            'admin' => ['role' => 'ROLE_SUPER_ADMIN', 'tenant_id' => null],
        ] as $persona => $attributes) {
            $email = $slug.'-'.$persona.'@example.test';
            $password = Str::random(48);
            $user = User::factory()->create($attributes + [
                'name' => 'Browser Listing '.ucfirst($persona), 'status' => 'ACTIVE',
                'email' => $email, 'password' => Hash::make($password),
            ]);
            $user->assignRole($attributes['role']);
            $fixtures[$persona] = ['email' => $email, 'password' => $password];
        }

        return $fixtures;
    });

    echo json_encode($fixture, JSON_THROW_ON_ERROR);
    exit;
}

if (($argv[1] ?? null) === '--fleet') {
    $fixture = DB::transaction(function (): array {
        $slug = 'browser-fleet-'.Str::lower(Str::random(12));
        $category = VendorCategory::firstOrCreate(['slug' => 'transport'], ['name' => 'Transport', 'booking_mode' => 'REQUEST_QUOTE']);
        $tenant = Tenant::create([
            'name' => 'Browser Fleet Test', 'slug' => $slug, 'business_type' => 'vendor',
            'vendor_category_id' => $category->id, 'timezone' => 'Asia/Karachi', 'verification_status' => 'APPROVED',
            'is_active' => true, 'marketplace_visible' => false, 'subscription_status' => 'ACTIVE',
            'subscription_expires_at' => now()->addMonth(),
        ]);
        $email = $slug.'@example.test';
        $password = Str::random(48);
        $owner = User::factory()->create([
            'name' => 'Browser Fleet Owner', 'email' => $email, 'password' => Hash::make($password),
            'role' => 'ROLE_TENANT_OWNER', 'tenant_id' => $tenant->id,
        ]);
        $owner->assignRole('ROLE_TENANT_OWNER');
        $booking = ServiceBooking::create([
            'tenant_id' => $tenant->id, 'vendor_category_id' => $category->id,
            'customer_id' => $owner->id, 'booking_reference' => ServiceBooking::generateReference(),
            'event_name' => 'Browser Fleet Booking', 'event_date' => today()->addDays(5)->toDateString(),
            'status' => 'CONFIRMED',
        ]);

        return ['email' => $email, 'password' => $password, 'reference' => $booking->booking_reference, 'date' => $booking->event_date->toDateString()];
    });

    echo json_encode($fixture, JSON_THROW_ON_ERROR);
    exit;
}

$tenant = Tenant::query()->where('slug', 'riwaj-grand')->firstOrFail();

$fixtures = DB::transaction(function () use ($tenant): array {
    $fixtures = [];
    foreach ([
        'admin' => ['role' => 'ROLE_SUPER_ADMIN', 'tenant_id' => null],
        'owner' => ['role' => 'ROLE_TENANT_OWNER', 'tenant_id' => $tenant->id],
        'customer' => ['role' => 'ROLE_CUSTOMER', 'tenant_id' => null],
    ] as $persona => $attributes) {
        $email = 'browser-'.$persona.'-'.Str::lower(Str::random(16)).'@example.test';
        $password = Str::random(48);
        $user = User::factory()->create($attributes + [
            'name' => 'Browser Test '.ucfirst($persona),
            'email' => $email,
            'password' => Hash::make($password),
        ]);
        $user->assignRole($attributes['role']);
        $fixtures[$persona] = ['email' => $email, 'password' => $password];
    }

    return $fixtures;
});

// Read by a local Playwright worker only; do not print into test reports.
echo json_encode($fixtures, JSON_THROW_ON_ERROR);
