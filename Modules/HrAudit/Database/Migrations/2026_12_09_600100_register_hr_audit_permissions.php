<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Support\Rbac\RbacSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Modules\HrAudit\Contracts\Data\HrAuditRoles;
use Spatie\Permission\PermissionRegistrar;

/*
 * Registers the hr_audit.* permissions
 * (database/seeders/data/hr-audit-permissions.php) and grants the sets of
 * Modules\HrAudit\Contracts\Data\HrAuditRoles to the default roles,
 * additively. Only the two audit roles are created here; any other missing
 * default role is left to `rbac:sync`, as everywhere else.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rbac = app(RbacSynchronizer::class);
        $rbac->syncCatalog();
        // Created bare; ensureRoles() below gives them their scope, labels and system mark.
        foreach ([HrAuditRoles::AUDITOR_ROLE, HrAuditRoles::HEAD_ROLE] as $name) {
            Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $rbac->ensureRoles(createMissing: false);
        $rbac->applyMatrix(RbacSynchronizer::MODE_ADDITIVE, onlyExisting: true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $names = array_column(require database_path('seeders/data/hr-audit-permissions.php'), 'name');
        Permission::query()->whereIn('name', $names)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
