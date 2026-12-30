<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a user used to delete their groups, stock records, events and forms
 * with them. The dashboard already refuses that (App\Services\UserAccess); now
 * the database refuses it too, for scripts and direct changes.
 *
 * Only the rule changes. No row is read, changed or checked.
 */
return new class extends Migration
{
    private const LINKS = [
        'groups' => 'user_id',
        'direct_online_groups' => 'user_id',
        'stocktaking_sessions' => 'user_id',
        'inventory_slips' => 'issued_by',
        'calendar_events' => 'user_id',
        'custom_forms' => 'user_id',
        'change_requests' => 'user_id',
        'inventory_transactions' => 'user_id',
    ];

    /** Seconds to wait for a busy table before giving up, so visitors are not kept waiting. */
    private const LOCK_WAIT = 5;

    /** SQLite can only rebuild a table safely outside a transaction. */
    public $withinTransaction = false;

    public function up(): void
    {
        $this->setRule('restrict');
    }

    public function down(): void
    {
        $this->setRule('cascade');
    }

    private function setRule(string $rule): void
    {
        // Every link has to be there before any is changed.
        foreach (self::LINKS as $table => $column) {
            $this->link($table, $column);
        }

        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->setRuleByRebuilding($rule);

            return;
        }

        $before = DB::selectOne('select @@session.lock_wait_timeout as wait, @@session.foreign_key_checks as checks');
        DB::statement('set session lock_wait_timeout = '.self::LOCK_WAIT);
        // Without this, one old row whose user is already gone would make the
        // change fail. It also lets the change happen without copying the table.
        DB::statement('set session foreign_key_checks = 0');

        try {
            foreach (self::LINKS as $table => $column) {
                $name = "{$table}_{$column}_foreign";
                // MariaDB cannot drop a rule and add one of the same name at
                // once, so it goes through a second name. Each step is one
                // statement: the table is never without a rule. What is already
                // done is skipped, so a run that gave up can be repeated.
                if ($this->link($table, $column)['on_delete'] !== $rule) {
                    $this->replace($table, $column, $this->link($table, $column)['name'] === $name ? "{$name}_new" : $name, $rule);
                }
                if ($this->link($table, $column)['name'] !== $name) {
                    $this->replace($table, $column, $name, $rule);
                }
            }
        } finally {
            DB::statement('set session foreign_key_checks = '.(int) $before->checks);
            DB::statement('set session lock_wait_timeout = '.(int) $before->wait);
        }
    }

    private function replace(string $table, string $column, string $newName, string $rule): void
    {
        $oldName = $this->link($table, $column)['name'];
        DB::statement("alter table `{$table}` drop foreign key `{$oldName}`, add constraint `{$newName}` foreign key (`{$column}`) references `users` (`id`) on delete {$rule}");
    }

    private function setRuleByRebuilding(string $rule): void
    {
        foreach (self::LINKS as $table => $column) {
            if ($this->link($table, $column)['on_delete'] === $rule) {
                continue;
            }
            Schema::table($table, function (Blueprint $blueprint) use ($column, $rule) {
                $blueprint->dropForeign([$column]);
                $blueprint->foreign($column)->references('id')->on('users')->onDelete($rule);
            });
        }
    }

    /** @return array{name: string|null, on_delete: string} */
    private function link(string $table, string $column): array
    {
        foreach (Schema::getForeignKeys($table) as $key) {
            if ($key['columns'] === [$column] && $key['foreign_table'] === 'users') {
                // MariaDB reports "restrict" as "no action"; to it they are the same.
                return ['name' => $key['name'], 'on_delete' => $key['on_delete'] === 'no action' ? 'restrict' : $key['on_delete']];
            }
        }

        throw new RuntimeException("No link from {$table}.{$column} to users was found. Nothing was changed.");
    }
};
