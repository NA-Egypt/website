<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * New permissions for groups, meetings and agendas, given to exactly the roles
 * that can do these things today. They only start to count when "groups" is
 * switched on in config/access.php. Nothing existing is changed or removed.
 */
return new class extends Migration
{
    private const GRANTS = [
        'view all groups and meetings' => ['super admin', 'rsc'],
        'manage online groups' => ['super admin', 'rsc'],
        'manage all group agendas' => ['super admin', 'rsc'],
        'manage all service body agendas' => ['super admin', 'rsc'],
        'manage own group' => ['super admin', 'gsr'],
        'view own service body groups' => ['super admin', 'ServiceBody'],
    ];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::GRANTS as $name => $roles) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'])
                    ->roles()->syncWithoutDetaching(Role::where('guard_name', 'web')->whereIn('name', $roles)->pluck('id')->all());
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
