<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * New permissions for committee reports and workgroups, given to exactly the
 * roles that can do these things today. They only start to count when
 * "reports" is switched on in config/access.php. Nothing existing is changed
 * or removed.
 */
return new class extends Migration
{
    private const GRANTS = [
        'review committee reports' => ['super admin', 'rsc'],
        'manage reports archive' => ['super admin', 'rsc'],
        'manage workgroups' => ['super admin', 'Committees', 'rsc', 'Workgroups'],
    ];

    /** Groups and service bodies wait for the release day; every other role does not. */
    private const EARLY = 'read reports before release day';

    private const WAITING = ['gsr', 'ServiceBody'];

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::GRANTS as $name => $roles) {
                $this->grant($name, Role::where('guard_name', 'web')->whereIn('name', $roles)->pluck('id')->all());
            }
            $this->grant(self::EARLY, Role::where('guard_name', 'web')->whereNotIn('name', self::WAITING)->pluck('id')->all());
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Their grants go with them; no other permission is touched.
        DB::transaction(fn () => Permission::where('guard_name', 'web')->whereIn('name', [...array_keys(self::GRANTS), self::EARLY])->get()->each->delete());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @param  array<int, int>  $roleIds */
    private function grant(string $name, array $roleIds): void
    {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'])->roles()->syncWithoutDetaching($roleIds);
    }
};
