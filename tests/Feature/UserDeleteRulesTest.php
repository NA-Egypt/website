<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserAccess;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserDeleteRulesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> table => column */
    private function owned(): array
    {
        return (new \ReflectionClassConstant(UserAccess::class, 'OWNED'))->getValue();
    }

    /** A row with only what the table insists on. */
    private function rowFor(string $table, string $column, int $userId): void
    {
        $row = [$column => $userId];
        foreach (Schema::getColumns($table) as $field) {
            if ($field['name'] === $column || $field['nullable'] || $field['default'] !== null || $field['auto_increment']) {
                continue;
            }
            // Check constraints list the allowed words of an enum column.
            $sql = DB::table('sqlite_master')->where('name', $table)->value('sql');
            $row[$field['name']] = match (true) {
                (bool) preg_match('/"'.$field['name'].'" in \(\'([^\']+)\'/', $sql, $word) => $word[1],
                str_contains($field['type'], 'int') => 1,
                (bool) preg_match('/date|time/', $field['type']) => '2026-01-01 10:00:00',
                default => 'x',
            };
        }
        // The row's other links do not matter here.
        DB::statement('PRAGMA defer_foreign_keys = ON');
        DB::table($table)->insert($row);
        DB::statement('PRAGMA defer_foreign_keys = OFF');
    }

    public function test_the_database_refuses_deleting_a_user_who_owns_records(): void
    {
        foreach ($this->owned() as $table => $column) {
            DB::beginTransaction();
            $user = User::factory()->create();
            $this->rowFor($table, $column, $user->id);
            $refused = false;
            try {
                DB::table('users')->where('id', $user->id)->delete();
            } catch (QueryException $problem) {
                $refused = str_contains($problem->getMessage(), 'FOREIGN KEY');
            }
            $left = DB::table($table)->where($column, $user->id)->count();
            DB::rollBack();

            $this->assertTrue($refused, $table);
            $this->assertSame(1, $left, $table);
        }
    }

    public function test_a_user_who_owns_nothing_can_still_be_deleted(): void
    {
        $user = User::factory()->create();

        app(UserAccess::class)->delete($user);

        $this->assertFalse(User::whereKey($user->id)->exists());
    }

    /**
     * The dashboard explains what blocks a delete from its own list. A table
     * missing there would give admins an error page, or lose records.
     */
    public function test_the_dashboard_knows_every_table_that_blocks_or_follows_a_delete(): void
    {
        // Lists of roles and sign-ins, which may go with the user.
        $mayFollow = ['role_user', 'legacy_role_user'];
        $found = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                if ($key['foreign_table'] === 'users' && $key['on_delete'] !== 'set null' && ! in_array($table, $mayFollow, true)) {
                    $found[$table] = $key['columns'][0];
                    $this->assertNotSame('cascade', $key['on_delete'], $table);
                }
            }
        }

        $this->assertEquals($this->owned(), $found);
    }

    public function test_the_change_can_be_undone_and_repeated(): void
    {
        $migration = require database_path('migrations/2026_12_31_100000_refuse_deleting_users_who_own_records.php');
        $rules = fn () => collect($this->owned())->map(fn ($column, $table) => collect(Schema::getForeignKeys($table))
            ->first(fn ($key) => $key['columns'] === [$column])['on_delete'])->unique()->values()->all();

        $this->assertSame(['restrict'], $rules());
        $migration->up();
        $this->assertSame(['restrict'], $rules());
        $migration->down();
        $this->assertSame(['cascade'], $rules());
        $migration->up();
        $this->assertSame(['restrict'], $rules());
    }
}
