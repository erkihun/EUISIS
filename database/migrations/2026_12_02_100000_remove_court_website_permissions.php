<?php

declare(strict_types=1);

use App\Support\Rbac\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/*
 * The court is a module of the system and has no website of its own (ADR 0051):
 * its announcements, landing page, About pages and terms screens are gone, and
 * so are the two permissions that only opened them. `court.settings.manage`
 * stays for the court dashboard's service health. The tables are left as they
 * are: nothing stored is deleted here.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'court.about.manage',
        'court.announcements.manage',
    ];

    public function up(): void
    {
        $ids = DB::table('permissions')->whereIn('name', self::PERMISSIONS)->where('guard_name', PermissionCatalog::GUARD)->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The court's website pages are gone; nothing to restore the permissions to.
    }
};
