<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccessRules;
use App\Support\RoleCatalog;
use Illuminate\Console\Command;

/**
 * Answers "is it safe to let permissions decide?": checks every person against
 * every rule both ways, and lists differences met in daily use. Read-only.
 */
class CompareAccess extends Command
{
    protected $signature = 'access:compare';

    protected $description = 'Compare access by role name with access by permission, for everyone';

    public function handle(): int
    {
        $people = User::with(['roles.permissions', 'permissions'])->get()
            ->reject(fn (User $user) => $user->hasRole(RoleCatalog::SUPER_ADMIN));
        $rows = [];
        $differences = 0;

        foreach (AccessRules::RULES as $rule => ['area' => $area]) {
            $old = $people->filter(fn (User $user) => AccessRules::byRole($user, $rule))->modelKeys();
            $new = $people->filter(fn (User $user) => AccessRules::byPermission($user, $rule))->modelKeys();
            $gain = array_diff($new, $old);
            $lose = array_diff($old, $new);
            $differences += count($gain) + count($lose);
            $rows[] = [$rule, AccessRules::usesPermissions($area) ? 'permissions' : 'roles', count($old), count($new), implode(' ', $gain) ?: '-', implode(' ', $lose) ?: '-'];
        }

        $this->table(['Rule', 'Decided by', 'By role', 'By permission', 'Would gain (user id)', 'Would lose (user id)'], $rows);

        $logged = [];
        foreach (glob(storage_path('logs/access-*.log')) ?: [] as $file) {
            array_push($logged, ...array_filter((array) file($file, FILE_IGNORE_NEW_LINES)));
        }
        $this->line(count($logged).' differences met in daily use (storage/logs/access-*.log)');
        foreach (array_slice($logged, -20) as $line) {
            $this->line('  '.$line);
        }

        return $differences + count($logged) === 0 ? self::SUCCESS : self::FAILURE;
    }
}
