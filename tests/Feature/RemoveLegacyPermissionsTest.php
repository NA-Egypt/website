<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Removing the old permissions named after roles, and putting them back. */
class RemoveLegacyPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private const NAMES = ['super admin', 'rsc', 'Committees', 'store', 'gsr', 'RCM', 'FAC', 'TR', 'Sec', 'Phoneline'];

    private const FILE = 'access/legacy-permissions-removed.json';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_31_150000_remove_legacy_permissions.php');
    }

    /** @return array<string, string> */
    private function tables(): array
    {
        return array_map(fn (array $order) => DB::table($order[0])->orderBy($order[1])->orderBy($order[2])->get()->toJson(), [
            'permissions' => ['permissions', 'id', 'name'], 'by role' => ['role_has_permissions', 'permission_id', 'role_id'],
            'direct' => ['model_has_permissions', 'permission_id', 'model_id'], 'roles' => ['roles', 'id', 'name'], 'people' => ['model_has_roles', 'role_id', 'model_id'],
        ]);
    }

    public function test_only_the_old_ones_go_and_all_of_it_can_be_put_back(): void
    {
        foreach ([...self::NAMES, 'manage own forms'] as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $role = Role::findOrCreate('ServiceBody', 'web')->givePermissionTo('RCM', 'FAC', 'Sec', 'manage own forms');
        $rsc = Role::findOrCreate('rsc', 'web')->givePermissionTo('rsc');
        $person = User::factory()->create()->assignRole($role, $rsc)->givePermissionTo('RCM', 'manage own forms');
        $before = $this->tables();
        $could = $person->getAllPermissions()->pluck('name');
        $this->assertContains('FAC', $could);

        $this->migration()->up();

        $this->assertSame([], Permission::whereIn('name', self::NAMES)->pluck('name')->all());
        $person = User::findOrFail($person->id);
        $this->assertTrue($person->hasRole('rsc'));
        $this->assertEqualsCanonicalizing($could->diff(self::NAMES)->values()->all(), $person->getAllPermissions()->pluck('name')->all());
        $this->assertSame([$before['roles'], $before['people']], [$this->tables()['roles'], $this->tables()['people']]);

        // Running it again must not replace the saved copy with an empty one.
        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame($before, $this->tables());
        $this->assertTrue(User::findOrFail($person->id)->hasDirectPermission('RCM'));
    }

    public function test_putting_back_skips_an_account_deleted_since(): void
    {
        Permission::findOrCreate('RCM', 'web');
        $person = User::factory()->create()->givePermissionTo('RCM');
        $this->migration()->up();
        $person->delete();
        DB::table('users')->where('id', $person->id)->delete();

        $this->migration()->down();

        $this->assertTrue(Permission::where('name', 'RCM')->exists());
        $this->assertSame(0, DB::table('model_has_permissions')->where('model_id', $person->id)->count());
    }

    public function test_nothing_is_removed_when_the_copy_cannot_be_saved(): void
    {
        Permission::findOrCreate('RCM', 'web');
        Storage::shouldReceive('disk->put')->andReturn(false);
        Storage::shouldReceive('disk->get')->andReturn(null);

        try {
            $this->migration()->up();
            $this->fail('It went on without a saved copy.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString(self::FILE, $e->getMessage());
        }
        $this->assertTrue(Permission::where('name', 'RCM')->exists());
    }

    public function test_a_new_installation_has_nothing_to_remove_or_put_back(): void
    {
        Permission::whereIn('name', self::NAMES)->delete();
        $before = $this->tables();

        $this->migration()->up();
        $this->migration()->down();

        $this->assertSame($before, $this->tables());
        Storage::disk('local')->assertMissing(self::FILE);
    }

    /** The roles with these names are asked about everywhere; the permissions must not be. */
    public function test_no_code_asks_about_the_removed_permissions(): void
    {
        foreach (['app', 'routes', 'resources/views', 'database/seeders'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $file) {
                $names = implode('|', array_map(fn (string $name) => preg_quote($name, '/'), self::NAMES));
                $this->assertDoesNotMatchRegularExpression(
                    "/(\\bcan|cannot|canAny|hasPermissionTo|hasAnyPermission|hasAllPermissions|hasDirectPermission|checkPermissionTo|givePermissionTo|allows|denies)\\((\\[?[^)\\]]*,\\s*|\\[)?['\"]({$names})['\"]|(permission|can):([^'\"]*[|])?({$names})['\"|]/",
                    (string) file_get_contents($file->getPathname()), $file->getPathname()
                );
            }
        }
    }
}
