<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * New permissions for literature, given to exactly the roles that can do these
 * things today. They only start to count when "literature" is switched on in
 * config/access.php. Nothing existing is changed or removed.
 */
return new class extends Migration
{
    private const GRANTS = [
        'reconcile literature' => ['super admin', 'Lit User', 'Committees'],
        'manage committee literature' => ['super admin', 'Lit User'],
        'fulfil literature requests' => ['super admin', 'Lit User', 'Store Manager'],
        'send literature requests' => ['super admin', 'Treasurer', 'ServiceBody'],
        'view group literature requests' => ['super admin', 'gsr'],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::GRANTS as $name => $roles) {
                $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
                $permission->roles()->syncWithoutDetaching(Role::where('guard_name', 'web')->whereIn('name', $roles)->pluck('id'));
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Their grants go with them; no other permission is touched.
        DB::transaction(fn () => Permission::where('guard_name', 'web')->whereIn('name', array_keys(self::GRANTS))->get()->each->delete());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
