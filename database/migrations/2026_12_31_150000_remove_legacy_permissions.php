<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

/**
 * Removes ten old permissions named after roles and positions. Nothing checks
 * them. The roles with the same names stay. The permissions, and which roles
 * and accounts (ids only) hold them, are written to a file first; down() puts
 * them back from it.
 */
return new class extends Migration
{
    private const NAMES = ['super admin', 'rsc', 'Committees', 'store', 'gsr', 'RCM', 'FAC', 'TR', 'Sec', 'Phoneline'];

    private const FILE = 'access/legacy-permissions-removed.json';

    /** Permissions first: the grants refer to them. */
    private const TABLES = ['permissions' => 'id', 'role_has_permissions' => 'permission_id', 'model_has_permissions' => 'permission_id'];

    public function up(): void
    {
        DB::transaction(function () {
            $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::NAMES)->lockForUpdate()->pluck('id')->all();
            if ($ids === []) {
                return;
            }

            $saved = [];
            foreach (self::TABLES as $table => $key) {
                $saved[$table] = DB::table($table)->whereIn($key, $ids)->get()->map(fn (object $row) => (array) $row)->all();
            }
            $json = json_encode($saved, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            Storage::disk('local')->put(self::FILE, $json);
            if (Storage::disk('local')->get(self::FILE) !== $json) {
                throw new RuntimeException('The old permissions could not be saved to '.self::FILE.', so nothing was removed.');
            }

            foreach (array_reverse(self::TABLES) as $table => $key) {
                DB::table($table)->whereIn($key, $ids)->delete();
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // No file means there was nothing to remove, as on a new installation.
        $json = Storage::disk('local')->get(self::FILE);
        if ($json === null) {
            return;
        }

        $saved = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($saved) {
            // Someone deleted since then does not get their grant back.
            $roles = DB::table('roles')->pluck('id')->all();
            $users = DB::table('users')->pluck('id')->all();
            $saved['role_has_permissions'] = array_filter($saved['role_has_permissions'], fn (array $row) => in_array($row['role_id'], $roles));
            $saved['model_has_permissions'] = array_filter($saved['model_has_permissions'], fn (array $row) => in_array($row['model_id'], $users));
            foreach (array_keys(self::TABLES) as $table) {
                DB::table($table)->insertOrIgnore(array_values($saved[$table]));
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
