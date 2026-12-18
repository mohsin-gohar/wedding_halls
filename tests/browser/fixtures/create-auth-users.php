<?php

use App\Models\Tenant;
use App\Models\User;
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
