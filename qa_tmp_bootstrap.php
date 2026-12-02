<?php

use App\Models\Booking;
use App\Models\Hall;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function persona(string $email, string $name, string $role, ?string $tenantId, string $status = 'ACTIVE'): User
{
    $u = User::firstOrCreate(
        ['email' => $email],
        [
            'name' => $name,
            'role' => $role,
            'tenant_id' => $tenantId,
            'status' => $status,
            'phone' => '+92 300 0000000',
            'password' => Hash::make('password'),
        ]
    );
    if (class_exists('Spatie\Permission\Models\Role') && 'web' && method_exists($u, 'assignRole')) {
        if ('web' && 'web') {
            $r = Spatie\Permission\Models\Role::findByName($role, 'web');
            if (! $u->hasRole($r)) {
                $u->assignRole($r);
            }
        }
    }
    return $u;
}

$tenantA = Tenant::where('slug', 'riwaj-grand')->firstOrFail();

persona('manager@riwajgrand.pk', 'QA Manager (Tenant A)', 'ROLE_MANAGER', $tenantA->id);
persona('accountant@riwajgrand.pk', 'QA Accountant (Tenant A)', 'ROLE_ACCOUNTANT', $tenantA->id);
persona('hr@riwajgrand.pk', 'QA HR Manager (Tenant A)', 'ROLE_HR_MANAGER', $tenantA->id);
persona('staff@riwajgrand.pk', 'QA Staff Member (Tenant A)', 'ROLE_STAFF_MEMBER', $tenantA->id);
persona('platform-support@riwajgrand.pk', 'QA Platform Support', 'ROLE_PLATFORM_SUPPORT', null);
persona('platform-finance@riwajgrand.pk', 'QA Platform Finance', 'ROLE_PLATFORM_FINANCE', null);
persona('pending@riwajgrand.pk', 'QA Pending User', 'ROLE_CUSTOMER', null, 'PENDING');
persona('suspended@riwajgrand.pk', 'QA Suspended User', 'ROLE_CUSTOMER', null, 'SUSPENDED');
persona('blocked@riwajgrand.pk', 'QA Blocked User', 'ROLE_CUSTOMER', null, 'BLOCKED');

// ---- Tenant B (isolation testing) ----
$tenantB = Tenant::firstOrCreate(
    ['slug' => 'noor-banquet-city'],
    [
        'name' => 'Noor Banquet City (QA Tenant B)',
        'subdomain' => 'noor-banquet-city',
        'email' => 'billing@noorbanquet.pk',
        'phone' => '+92 42 111222333',
        'address' => 'QA Address, Lahore',
        'city' => 'Lahore',
        'subscription_plan' => 'ENTERPRISE',
        'subscription_status' => 'ACTIVE',
        'billing_cycle' => 'YEARLY',
        'subscription_expires_at' => now()->addYear(),
        'currency' => 'PKR',
        'verification_status' => 'APPROVED',
        'is_active' => true,
        'marketplace_visible' => true,
    ]
);

$ownerB = persona('owner@noorbanquet.pk', 'QA Owner (Tenant B)', 'ROLE_TENANT_OWNER', $tenantB->id);
persona('manager@noorbanquet.pk', 'QA Manager (Tenant B)', 'ROLE_MANAGER', $tenantB->id);
persona('vendor@noorbanquet.pk', 'QA Vendor (Tenant B)', 'ROLE_VENDOR_OWNER', $tenantB->id);

$venueB = Venue::firstOrCreate(
    ['slug' => 'noor-banquet-complex'],
    [
        'tenant_id' => $tenantB->id,
        'name' => 'Noor Banquet Complex (Tenant B)',
        'city' => 'Lahore',
        'area' => 'QA Area',
        'address' => 'QA Address, Lahore',
        'phone' => '+92 42 111222333',
        'email' => 'info@noorbanquet.pk',
        'description' => 'Disposable QA venue for tenant isolation testing.',
        'is_active' => true,
    ]
);

$hallB = Hall::firstOrCreate(
    ['slug' => 'noor-crystal-hall'],
    [
        'tenant_id' => $tenantB->id,
        'venue_id' => $venueB->id,
        'name' => 'Noor Crystal Hall (Tenant B)',
        'tagline' => 'QA hall only',
        'min_capacity' => 100,
        'max_capacity' => 500,
        'base_rent' => 90000.00,
        'description' => 'Disposable QA hall.',
        'policies' => 'QA policy.',
        'services' => [],
        'has_air_conditioning' => true,
        'is_active' => true,
    ]
);

$packageB = Package::firstOrCreate(
    ['tenant_id' => $tenantB->id, 'name' => 'QA Tenant B Menu'],
    [
        'description' => 'Disposable QA package.',
        'per_head_price' => 1500.00,
        'min_guests' => 50,
        'is_active' => true,
    ]
);

$bookingB = Booking::firstOrCreate(
    ['booking_reference' => 'QA-TB-BK-0001'],
    [
        'tenant_id' => $tenantB->id,
        'hall_id' => $hallB->id,
        'package_id' => $packageB->id,
        'created_by_user_id' => $ownerB->id,
        'customer_name' => 'Tenant B QA Client',
        'customer_phone' => '+92 300 9998888',
        'customer_email' => 'tenantb-client@example.com',
        'event_type' => 'Barat',
        'event_date' => now()->addDays(5)->toDateString(),
        'slot_type' => 'EVENING',
        'guest_count' => 200,
        'per_head_rate' => 1500.00,
        'hall_rent' => 90000.00,
        'addons_total' => 5000.00,
        'discount_amount' => 0,
        'tax_amount' => 9500.00,
        'grand_total' => 395000.00,
        'advance_paid' => 100000.00,
        'balance_due' => 295000.00,
        'status' => 'CONFIRMED',
        'notes' => 'QA isolation booking - Tenant B secret marker NOOR-TB-SECRET.',
    ]
);

Payment::firstOrCreate(
    ['receipt_no' => 'QA-TB-RCP-0001'],
    [
        'tenant_id' => $tenantB->id,
        'booking_id' => $bookingB->id,
        'amount' => 100000.00,
        'payment_type' => 'TOKEN_ADVANCE',
        'payment_method' => 'CASH',
        'received_by_user_id' => $ownerB->id,
        'notes' => 'QA Tenant B secret payment marker NOOR-TB-SECRET.',
    ]
);

echo "TENANT_A={$tenantA->id}\nTENANT_B={$tenantB->id}\nBOOKING_B={$bookingB->id}\n";
echo 'USERS='.User::count()."\nTENANTS=".Tenant::count()."\nBOOKINGS=".Booking::count()."\n";
foreach (User::orderBy('id')->get(['id', 'email', 'role', 'status', 'tenant_id']) as $u) {
    echo "{$u->id}|{$u->email}|{$u->role}|{$u->status}|".($u->tenant_id ?? 'null')."\n";
}
