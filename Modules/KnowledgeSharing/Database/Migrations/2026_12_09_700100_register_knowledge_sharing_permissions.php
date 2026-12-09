<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Support\Rbac\DefaultRoleMatrix;
use App\Support\Rbac\RbacSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Modules\KnowledgeSharing\Contracts\Data\KnowledgeSharingRoles;
use Spatie\Permission\PermissionRegistrar;

/*
 * Registers the knowledge_sharing.* permissions
 * (database/seeders/data/knowledge-sharing-permissions.php), creates the two
 * central roles (Knowledge Reviewer, Knowledge Administrator) and grants the
 * sets of Modules\KnowledgeSharing\Contracts\Data\KnowledgeSharingRoles to the
 * default roles that already exist, additively.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rbac = app(RbacSynchronizer::class);
        $rbac->syncCatalog();
        // Only this module's two roles are created; ensureRoles then fills their descriptions.
        foreach (KnowledgeSharingRoles::CENTRAL_ROLES as $name) {
            Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['scope_type' => DefaultRoleMatrix::SCOPE_GLOBAL]);
        }
        $rbac->ensureRoles(createMissing: false);
        $rbac->applyMatrix(RbacSynchronizer::MODE_ADDITIVE, onlyExisting: true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $names = array_column(require database_path('seeders/data/knowledge-sharing-permissions.php'), 'name');
        Permission::query()->whereIn('name', $names)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
