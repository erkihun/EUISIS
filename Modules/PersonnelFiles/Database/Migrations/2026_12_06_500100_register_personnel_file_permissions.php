<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Support\Rbac\RbacSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Modules\PersonnelFiles\Contracts\Data\PersonnelFileRoles;
use Spatie\Permission\PermissionRegistrar;

/*
 * Registers the personnel_files.* permissions
 * (database/seeders/data/personnel-file-permissions.php) and grants the sets
 * of Modules\PersonnelFiles\Contracts\Data\PersonnelFileRoles to the default
 * roles, additively. Only the two records roles are created here; any other
 * missing default role is left to `rbac:sync`, as everywhere else.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rbac = app(RbacSynchronizer::class);
        $rbac->syncCatalog();
        // Created bare; ensureRoles() below gives them their scope, labels and system mark.
        foreach ([PersonnelFileRoles::RECORDS_ROLE, PersonnelFileRoles::CENTRAL_ROLE] as $name) {
            Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $rbac->ensureRoles(createMissing: false);
        $rbac->applyMatrix(RbacSynchronizer::MODE_ADDITIVE, onlyExisting: true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $names = array_column(require database_path('seeders/data/personnel-file-permissions.php'), 'name');
        Permission::query()->whereIn('name', $names)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
