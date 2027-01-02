<?php
// Generate from the actual Laravel matrix without booting or opening a database.
declare(strict_types=1);
require __DIR__.'/../../app/Support/PermissionMatrix.php';
$matrix = \App\Support\PermissionMatrix::class;
$grants = [];
foreach ($matrix::allRoles() as $role) {
    $grants[$role] = $matrix::permissionsForRole($role);
}
echo "export const grants = ".json_encode($grants, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).";\n";
echo "export const permissions = ".json_encode($matrix::allPermissions(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).";\n";
