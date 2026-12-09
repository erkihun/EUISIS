<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Support\Rbac\RbacSynchronizer;
use Illuminate\Database\Migrations\Migration;
use Modules\Training\Contracts\Data\TrainingRoles;
use Spatie\Permission\PermissionRegistrar;

/*
 * Registers the training.* permissions
 * (database/seeders/data/training-permissions.php), creates the Training
 * Coordinator role and grants the sets of
 * Modules\Training\Contracts\Data\TrainingRoles to the default roles that
 * already exist, additively.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rbac = app(RbacSynchronizer::class);
        $rbac->syncCatalog();
        // Only the module's own role is created here; ensureRoles then fills in its scope and descriptions.
        Role::query()->firstOrCreate(['name' => TrainingRoles::COORDINATOR_ROLE, 'guard_name' => 'web']);
        $rbac->ensureRoles(createMissing: false);
        $rbac->applyMatrix(RbacSynchronizer::MODE_ADDITIVE, onlyExisting: true);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $names = array_column(require database_path('seeders/data/training-permissions.php'), 'name');
        Permission::query()->whereIn('name', $names)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
