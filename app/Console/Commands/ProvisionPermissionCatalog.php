<?php

namespace App\Console\Commands;

use App\Support\PermissionMatrix;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ProvisionPermissionCatalog extends Command
{
    protected $signature = 'rbac:catalog {--apply : Create missing canonical roles and permissions only}';

    protected $description = 'Verify or provision the RBAC catalog without changing existing role grants or user assignments';

    public function handle(): int
    {
        $state = $this->inspectCatalog();

        if ($state['drift'] !== []) {
            $this->error('Existing role grants differ from the declared matrix: '.implode(', ', $state['drift']).'. Review the differences separately; no grants changed.');

            return self::FAILURE;
        }

        if ($state['roles'] === [] && $state['permissions'] === []) {
            $this->info('Permission catalog is complete.');

            return self::SUCCESS;
        }

        if (! $this->option('apply')) {
            $this->error(sprintf('Permission catalog incomplete: %d missing roles, %d missing permissions. Run rbac:catalog --apply after backup verification.', count($state['roles']), count($state['permissions'])));

            return self::FAILURE;
        }

        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        try {
            DB::transaction(function (): void {
                $state = $this->inspectCatalog();
                if ($state['drift'] !== []) {
                    throw new RuntimeException('Existing role grants changed before provisioning.');
                }

                foreach ($state['permissions'] as $name) {
                    Permission::findOrCreate($name, 'web');
                }

                foreach ($state['roles'] as $name) {
                    $role = Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                    if ($role->wasRecentlyCreated) {
                        $role->syncPermissions(PermissionMatrix::permissionsForRole($name));
                    }
                }

                $after = $this->inspectCatalog();
                if ($after['roles'] !== [] || $after['permissions'] !== [] || $after['drift'] !== []) {
                    throw new RuntimeException('Permission catalog is incomplete or changed concurrently.');
                }
            });
        } catch (RuntimeException) {
            $this->error('Permission catalog provisioning failed; no partial catalog update was committed.');

            return self::FAILURE;
        } finally {
            $registrar->forgetCachedPermissions();
        }

        $this->info('Permission catalog created. Existing role grants and user assignments were not changed.');

        return self::SUCCESS;
    }

    /**
     * @return array{roles: list<string>, permissions: list<string>, drift: list<string>}
     */
    private function inspectCatalog(): array
    {
        $expectedPermissions = PermissionMatrix::allPermissions();
        $actualPermissions = Permission::query()->where('guard_name', 'web')->whereIn('name', $expectedPermissions)->pluck('name')->all();
        $roles = Role::query()->where('guard_name', 'web')->whereIn('name', PermissionMatrix::allRoles())->with('permissions')->get()->keyBy('name');
        $missing = [];
        $drift = [];

        foreach (PermissionMatrix::allRoles() as $name) {
            $role = $roles->get($name);
            if ($role === null) {
                $missing[] = $name;

                continue;
            }

            $expected = PermissionMatrix::permissionsForRole($name);
            $actual = $role->permissions->pluck('name')->all();
            if (array_diff($expected, $actual) !== [] || array_diff($actual, $expected) !== []) {
                $drift[] = $name;
            }
        }

        return [
            'roles' => $missing,
            'permissions' => array_values(array_diff($expectedPermissions, $actualPermissions)),
            'drift' => $drift,
        ];
    }
}
