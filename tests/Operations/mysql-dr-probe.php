<?php

use App\Models\PlatformSetting;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$config = DB::connection()->getConfig();
if (! $app->environment('testing') || ($config['driver'] ?? null) !== 'mysql'
    || ($config['database'] ?? null) !== 'riwaj_grand_test'
    || ! in_array($config['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true)
    || DB::connection()->getPdo()->inTransaction()) {
    fwrite(STDERR, "DR probe only runs on the disposable MySQL CI database.\n");
    exit(1);
}

PlatformSetting::set('dr.ci.committed.probe', 'synthetic-ci-restore-verified', 'scalar', 'Disposable committed restore probe');
echo "Committed synthetic restore probe.\n";
