<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * "manage helpline" was asked for in the code but never existed on the live
 * site. It goes to whoever can use the helpline pages today: the Phoneline
 * role, and the two addresses the code lets in by name if they do not already
 * have it through that role. Nothing existing is changed or removed.
 */
return new class extends Migration
{
    private const NAME = 'manage helpline';

    private const ADDRESSES = ['phone@naegypt.org', 'pr@naegypt.org'];

    public function up(): void
    {
        DB::transaction(function () {
            $permission = Permission::firstOrCreate(['name' => self::NAME, 'guard_name' => 'web']);
            $permission->roles()->syncWithoutDetaching(Role::where('guard_name', 'web')->whereIn('name', ['super admin', 'Phoneline'])->pluck('id'));

            foreach (User::with('roles')->whereIn('email', self::ADDRESSES)->get() as $user) {
                if (! $user->hasRole(['super admin', 'Phoneline'])) {
                    $user->permissions()->syncWithoutDetaching([$permission->id]);
                }
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Its grants go with it; no other permission is touched.
        DB::transaction(fn () => Permission::where('guard_name', 'web')->where('name', self::NAME)->get()->each->delete());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
