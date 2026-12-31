<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use App\Support\RoleCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        (new \ReflectionProperty(Model::class, 'guardableColumns'))->setValue(null, []);
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        foreach ([...RoleCatalog::PROTECTED, 'Form Builder'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        foreach (['manage store', 'manage own forms', 'view lit ledger', ...Permission::NO_EFFECT] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $this->admin = $this->person('Admin Person', 'super admin');
        $this->actingAs($this->admin);
    }

    private function person(string $name, string ...$roles): User
    {
        $user = User::factory()->create(['display_name' => $name]);
        $user->assignRole($roles);

        return $user;
    }

    private function idOf(string $permission): string
    {
        return (string) Permission::findByName($permission, 'web')->id;
    }

    /** @return array<int, string> */
    private function permissionsOf(Role $role): array
    {
        return $role->permissions()->orderBy('name')->pluck('name')->all();
    }

    public function test_role_form_saves_name_description_and_permissions_together(): void
    {
        $role = Role::create(['name' => 'Helper']);
        $role->givePermissionTo('manage store', 'approve literature requests');
        $user = $this->person('Helper Person', 'Helper');

        $this->get(route('roles.edit', $role))->assertOk()
            ->assertSee('Helper Person')
            ->assertSee(trans_choice('access_pages.affects', 1))
            ->assertSee(__('access_pages.kept'));

        $this->put(route('roles.update', $role), [
            'name' => 'Helpers', 'description' => 'Help out', 'with_permissions' => '1', 'permissions' => [$this->idOf('manage own forms')],
        ])->assertRedirect(route('roles.index'))->assertSessionHas('success');

        $role = $role->fresh();
        $this->assertSame(['Helpers', 'Help out'], [$role->name, $role->description]);
        $this->assertSame(['approve literature requests', 'manage own forms'], $this->permissionsOf($role));
        $user = User::find($user->id);
        $this->assertTrue($user->can('manage own forms'));
        $this->assertFalse($user->can('manage store'));
    }

    public function test_all_shown_permissions_can_be_switched_off(): void
    {
        $role = Role::findByName('Workgroups');
        $role->givePermissionTo('manage store');

        $this->put(route('roles.update', $role), ['name' => 'Workgroups', 'with_permissions' => '1'])->assertSessionHas('success');

        // Those that do not count yet are not shown, so they are kept.
        $this->assertSame([], array_diff($this->permissionsOf($role), Permission::notOffered()));
    }

    public function test_an_update_without_the_switches_leaves_permissions_alone(): void
    {
        $role = Role::findByName('gsr');
        $role->givePermissionTo('manage store');

        $this->putJson(route('roles.update', $role), ['name' => 'gsr', 'description' => 'x'])->assertOk();

        $this->assertSame(['manage store'], $this->permissionsOf($role));
    }

    public function test_opening_and_saving_every_role_unchanged_changes_nothing(): void
    {
        foreach (Role::all() as $role) {
            $role->syncPermissions(['manage store', 'view lit ledger', 'approve literature requests', 'approve sb agenda']);
            $before = $this->permissionsOf($role);

            $dom = new \DOMDocument;
            @$dom->loadHTML($this->get(route('roles.edit', $role))->assertOk()->getContent());
            $xpath = new \DOMXPath($dom);
            $input = ['name' => $xpath->query("//input[@id='name']")->item(0)->getAttribute('value')];
            if ($xpath->query("//input[@name='with_permissions']")->length) {
                $input['with_permissions'] = '1';
                $input['permissions'] = array_map(fn ($node) => $node->getAttribute('value'),
                    iterator_to_array($xpath->query("//input[@name='permissions[]'][@checked]")));
            }
            $this->put(route('roles.update', $role), $input)->assertSessionHas('success');

            $this->assertSame($before, $this->permissionsOf($role), $role->name);
        }
    }

    public function test_built_in_role_cannot_be_renamed_even_by_capital_letters(): void
    {
        $role = Role::findByName('gsr');

        foreach (['GSR', 'Other'] as $name) {
            $this->putJson(route('roles.update', $role), ['name' => $name])->assertUnprocessable();
        }
        $this->put(route('roles.update', $role), ['name' => 'GSR', 'with_permissions' => '1', 'permissions' => [$this->idOf('manage store')]])
            ->assertSessionHas('error');

        $this->assertSame('gsr', $role->fresh()->name);
        $this->assertSame([], $this->permissionsOf($role));
    }

    public function test_super_admin_permissions_are_not_edited(): void
    {
        $role = Role::findByName('super admin');
        $role->syncPermissions(['manage store']);

        $this->get(route('roles.edit', $role))->assertOk()->assertSee(__('access_pages.admin_all'))->assertDontSee('name="with_permissions"', false);
        $this->put(route('roles.update', $role), ['name' => 'super admin', 'with_permissions' => '1'])->assertSessionHas('success');

        $this->assertSame(['manage store'], $this->permissionsOf($role));
    }

    public function test_duplicate_starts_with_the_same_permissions_and_warns_about_built_in_roles(): void
    {
        $role = Role::findByName('Store Manager');
        $role->syncPermissions(['manage store']);
        $id = $this->idOf('manage store');

        $this->get(route('roles.create', ['from' => $role->id]))->assertOk()
            ->assertSee(__('access_pages.copy_warning', ['name' => RoleCatalog::label('Store Manager')]))
            ->assertSeeInOrder(['value="'.$id.'"', 'checked', '</label>'], false);
        $this->get(route('roles.create', ['from' => 999999]))->assertOk();

        $this->post(route('roles.store'), ['name' => 'Store Helper', 'permissions' => [$id]])->assertSessionHas('success');
        $this->assertSame(['manage store'], $this->permissionsOf(Role::findByName('Store Helper')));
        $this->assertSame(['manage store'], $this->permissionsOf($role));
    }

    public function test_guide_shows_roles_and_people_and_marks_permissions_without_effect(): void
    {
        $role = Role::findByName('Store Manager');
        $role->givePermissionTo('manage store');
        $role->users()->detach(); // a migration adds one
        $this->person('Store Person', 'Store Manager');
        $this->person('Direct Person')->givePermissionTo('manage store', 'approve literature requests');

        $page = $this->get(route('permissions.index'))->assertOk()
            ->assertSee('Direct Person')
            ->assertSee(RoleCatalog::label('Store Manager'))
            ->assertSee(__('access_pages.old_title'))
            ->assertSee(__('access_pages.no_effect'))
            ->assertDontSee('Admin Person</a>', false);
        $counts = $page->viewData('groupedPermissions')['store']['permissions']->pluck('holder_count', 'name');
        $this->assertSame(2, $counts['manage store']);
    }

    /** The guide's "no effect" claim has to stay true when code changes. */
    public function test_code_checks_none_of_the_permissions_marked_as_having_no_effect(): void
    {
        $code = '';
        foreach (['app', 'routes', 'resources/views'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $file) {
                $code .= file_get_contents($file->getPathname());
            }
        }
        foreach (Permission::NO_EFFECT as $name) {
            $quoted = preg_quote($name, '/');
            $this->assertDoesNotMatchRegularExpression(
                "/(\\bcan|cannot|canAny|hasPermissionTo|hasAnyPermission|hasDirectPermission|checkPermissionTo|allows|denies)\\(\\[?[^)\\]]*['\"]{$quoted}['\"]|(permission|can):([^'\"]*[|])?{$quoted}['\"|]/",
                $code, $name
            );
        }
    }

    public function test_the_three_pages_link_to_each_other_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            foreach (['users.index', 'roles.index', 'permissions.index', 'roles.create'] as $route) {
                $this->get(route($route))->assertOk()
                    ->assertSeeInOrder([__('access_pages.users'), __('access_pages.roles'), __('access_pages.guide')])
                    ->assertDontSee('access_pages.');
            }
        }
        $this->assertSame(array_keys(trans('access_pages', [], 'en')), array_keys(trans('access_pages', [], 'ar')));
    }

    public function test_only_super_admins_open_the_role_pages(): void
    {
        $role = Role::findByName('gsr');
        $this->actingAs($this->person('Rsc Person', 'rsc'));

        foreach ([route('roles.index'), route('roles.edit', $role), route('roles.create'), route('permissions.index')] as $url) {
            $this->assertNotSame(200, $this->get($url)->getStatusCode());
        }
        $this->put(route('roles.update', $role), ['name' => 'gsr', 'with_permissions' => '1', 'permissions' => [$this->idOf('manage store')]]);
        $this->assertSame([], $this->permissionsOf($role));
    }
}
