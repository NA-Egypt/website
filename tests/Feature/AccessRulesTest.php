<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use App\Services\AccessRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccessRulesTest extends TestCase
{
    use RefreshDatabase;

    private const RULE = 'fulfil service body requests';

    private const PERMISSION = 'fulfil literature requests';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        foreach (['super admin', 'Lit User', 'Store Manager', 'gsr'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    /** Undo the grants, so that role and permission disagree. */
    private function withoutGrants(): void
    {
        Permission::findByName(self::PERMISSION)->syncRoles([]);
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_31_110000_add_literature_permissions.php');
    }

    private function person(?string $role = null, ?string $permission = null): User
    {
        $user = User::factory()->create();
        $role === null ?: $user->assignRole($role);
        $permission === null ?: $user->givePermissionTo($permission);

        return $user;
    }

    private function differences(): array
    {
        return array_map(fn ($record) => $record->context, Log::channel('access')->getLogger()->getHandlers()[0]->getRecords());
    }

    public function test_the_role_decides_and_a_difference_is_written_down_once_a_day(): void
    {
        $this->withoutGrants();
        $byRole = $this->person('Lit User');
        $byPermission = $this->person(permission: self::PERMISSION);

        foreach (range(1, 3) as $visit) {
            $this->assertTrue(AccessRules::allows($byRole, self::RULE));
            $this->assertFalse(AccessRules::allows($byPermission, self::RULE));
        }

        $this->assertSame([
            ['user_id' => $byRole->id, 'rule' => self::RULE, 'permission_says' => 'no'],
            ['user_id' => $byPermission->id, 'rule' => self::RULE, 'permission_says' => 'yes'],
        ], $this->differences());

        $this->travel(1)->days();
        AccessRules::allows($byRole, self::RULE);
        $this->assertCount(3, $this->differences());
    }

    public function test_the_permission_decides_once_the_area_is_switched_and_can_be_switched_back(): void
    {
        $this->withoutGrants();
        $byRole = $this->person('Lit User');
        $byPermission = $this->person(permission: self::PERMISSION);

        config(['access.by_permission' => ['literature']]);
        $this->assertFalse(AccessRules::allows($byRole, self::RULE));
        $this->assertTrue(AccessRules::allows($byPermission, self::RULE));

        config(['access.by_permission' => []]);
        $this->assertTrue(AccessRules::allows($byRole, self::RULE));
        $this->assertFalse(AccessRules::allows($byPermission, self::RULE));
    }

    public function test_a_super_admin_is_always_allowed_and_never_compared(): void
    {
        $admin = $this->person('super admin');
        foreach ([[], ['literature']] as $switched) {
            config(['access.by_permission' => $switched]);
            foreach (array_keys(AccessRules::RULES) as $rule) {
                $this->assertTrue(AccessRules::allows($admin, $rule));
            }
        }
        $this->assertSame([], $this->differences());
    }

    public function test_a_failure_while_comparing_never_changes_the_answer(): void
    {
        $byRole = $this->person('Lit User');
        $nobody = $this->person();

        // The new check itself fails.
        Gate::before(function ($user, $ability) {
            throw_if($ability === self::PERMISSION, new \RuntimeException('broken'));
        });
        $this->assertTrue(AccessRules::allows($byRole, self::RULE));
        $this->assertFalse(AccessRules::allows($nobody, self::RULE));
    }

    public function test_a_failure_while_writing_down_never_changes_the_answer(): void
    {
        $byRole = $this->person('Lit User');
        Cache::shouldReceive('add')->andThrow(new \RuntimeException('cache is down'));

        $this->assertTrue(AccessRules::allows($byRole, self::RULE));
    }

    public function test_it_works_before_the_permissions_exist(): void
    {
        $this->migration()->down();
        $this->assertFalse(Permission::where('name', self::PERMISSION)->exists());

        $this->assertTrue(AccessRules::allows($this->person('Lit User'), self::RULE));
        $this->assertFalse(AccessRules::allows($this->person('gsr'), self::RULE));
    }

    public function test_the_migration_only_adds_and_can_be_undone_and_repeated(): void
    {
        $other = Permission::findOrCreate('manage store', 'web');
        Role::findByName('Store Manager')->givePermissionTo($other);
        $grants = fn () => Role::with('permissions')->get()->mapWithKeys(fn (Role $role) => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()])->all();
        $this->migration()->down();
        $before = $grants();

        $this->migration()->up();
        $this->migration()->up();
        $after = $grants();
        $added = [
            'super admin' => ['fulfil literature requests', 'manage committee literature', 'reconcile literature', 'send literature requests', 'view group literature requests'],
            'Lit User' => ['fulfil literature requests', 'manage committee literature', 'reconcile literature'],
            'Store Manager' => ['fulfil literature requests'], 'Committees' => ['reconcile literature'],
            'Treasurer' => ['send literature requests'], 'ServiceBody' => ['send literature requests'], 'gsr' => ['view group literature requests'],
        ];
        $this->assertSame(array_keys($before), array_keys($after), 'It must not create or remove roles.');
        foreach ($after as $role => $permissions) {
            $this->assertSame($added[$role] ?? [], array_values(array_diff($permissions, $before[$role])), $role);
            $this->assertSame([], array_diff($before[$role], $permissions), $role);
        }

        $this->migration()->down();
        $this->assertSame($before, $grants());
    }

    public function test_the_helpline_migration_only_adds_and_can_be_undone(): void
    {
        $migration = require database_path('migrations/2026_12_31_120000_add_helpline_permission.php');
        $migration->down();
        $accounts = fn () => array_map(fn (string $email) => User::firstWhere('email', $email) ?? User::factory()->create(['email' => $email]), ['phone@naegypt.org', 'pr@naegypt.org']);
        [$phone, $pr] = $accounts();
        $phone->syncRoles([Role::findOrCreate('Phoneline', 'web')]);
        $pr->syncRoles([Role::findOrCreate('Committees', 'web')]);
        $kept = Permission::findOrCreate('view lit ledger', 'web');
        $pr->syncPermissions([$kept]);
        $other = $this->person('gsr');

        $migration->up();
        $migration->up();
        $has = fn (User $user) => $user->fresh()->getDirectPermissions()->pluck('name')->sort()->values()->all();
        $this->assertSame([], $has($phone), 'The role already covers this account.');
        $this->assertSame(['manage helpline', 'view lit ledger'], $has($pr));
        $this->assertTrue($phone->fresh()->can('manage helpline'));
        $this->assertFalse($other->fresh()->can('manage helpline'));

        $migration->down();
        $this->assertSame(['view lit ledger'], $has($pr));
    }

    public function test_the_reports_migration_only_adds_and_can_be_undone(): void
    {
        $migration = require database_path('migrations/2026_12_31_130000_add_report_permissions.php');
        $migration->down();
        foreach (['Committees', 'rsc', 'Workgroups', 'ServiceBody', 'Treasurer'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        Role::findByName('rsc')->givePermissionTo(Permission::findOrCreate('view lit ledger', 'web'));
        $grants = fn () => Role::with('permissions')->get()->mapWithKeys(fn (Role $role) => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()])->all();
        $before = $grants();

        $migration->up();
        $migration->up();
        $after = $grants();
        $all = ['manage reports archive', 'manage workgroups', 'read reports before release day', 'review committee reports'];
        $added = [
            'super admin' => $all, 'rsc' => $all, 'gsr' => [], 'ServiceBody' => [],
            'Committees' => ['manage workgroups', 'read reports before release day'], 'Workgroups' => ['manage workgroups', 'read reports before release day'],
        ];
        foreach ($after as $role => $permissions) {
            $this->assertSame($added[$role] ?? ['read reports before release day'], array_values(array_diff($permissions, $before[$role])), $role);
            $this->assertSame([], array_diff($before[$role], $permissions), $role);
        }

        $migration->down();
        $this->assertSame($before, $grants());
    }

    public function test_the_groups_migration_only_adds_and_can_be_undone(): void
    {
        $migration = require database_path('migrations/2026_12_31_140000_add_group_permissions.php');
        $migration->down();
        foreach (['Committees', 'rsc', 'ServiceBody', 'gsr'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        Role::findByName('rsc')->givePermissionTo(Permission::findOrCreate('approve sb agenda', 'web'));
        $grants = fn () => Role::with('permissions')->get()->mapWithKeys(fn (Role $role) => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()])->all();
        $before = $grants();

        $migration->up();
        $migration->up();
        $after = $grants();
        $rsc = ['manage all group agendas', 'manage all service body agendas', 'manage online groups', 'view all groups and meetings'];
        $added = [
            'super admin' => ['manage all group agendas', 'manage all service body agendas', 'manage online groups', 'manage own group', 'view all groups and meetings', 'view own service body groups'],
            'rsc' => $rsc, 'gsr' => ['manage own group'], 'ServiceBody' => ['view own service body groups'],
        ];
        foreach ($after as $role => $permissions) {
            $this->assertSame($added[$role] ?? [], array_values(array_diff($permissions, $before[$role])), $role);
            $this->assertSame([], array_diff($before[$role], $permissions), $role);
        }

        $migration->down();
        $this->assertSame($before, $grants());
    }

    public function test_the_report_lists_who_would_gain_or_lose(): void
    {
        $this->person('Lit User');
        $people = User::role(['Lit User', 'Store Manager'])->count();
        $row = function (string $rule): string {
            Artisan::call('access:compare');

            return (string) collect(explode("\n", Artisan::output()))->first(fn (string $line) => str_contains($line, "| $rule "));
        };
        $this->assertMatchesRegularExpression("/roles +\| {$people} +\| {$people} +\| - +\| - +\|/", $row(self::RULE));

        $gains = $this->person(permission: self::PERMISSION);
        $this->assertMatchesRegularExpression("/\| {$people} +\| ".($people + 1)." +\| {$gains->id} +\| - +\|/", $row(self::RULE));
        $this->assertSame(1, Artisan::call('access:compare'));
    }

    public function test_store_prices_are_only_compared_for_people_who_manage_the_store(): void
    {
        $rule = 'change prices in the store list';
        Role::findOrCreate('Committees', 'web');
        Permission::findOrCreate('manage store', 'web');

        $this->assertFalse(AccessRules::allows($this->person('Committees'), $rule));
        $this->assertSame([], $this->differences());

        // Both a committee and the store: allowed today, and worth knowing about.
        $both = $this->person('Committees', 'manage store');
        $this->assertTrue(AccessRules::allows($both, $rule));
        $this->assertSame([['user_id' => $both->id, 'rule' => $rule, 'permission_says' => 'no']], $this->differences());
    }

    public function test_new_permissions_are_offered_only_once_they_count(): void
    {
        $this->migration()->up();
        $admin = $this->person('super admin');
        $someone = $this->person();
        $form = fn () => $this->actingAs($admin)->get(route('users.edit', $someone))->assertOk()->getContent();
        $label = __('permissions.items.'.self::PERMISSION.'.label');

        $this->assertStringNotContainsString($label, $form());
        $this->actingAs($admin)->get(route('permissions.index'))->assertSee($label)->assertSee(__('access_pages.not_in_effect_yet'));

        config(['access.by_permission' => ['literature', 'helpline', 'analytics', 'reports', 'groups']]);
        $this->assertStringContainsString($label, $form());
        $this->actingAs($admin)->get(route('permissions.index'))->assertDontSee(__('access_pages.not_in_effect_yet'));
    }

    public function test_an_old_permission_is_no_longer_offered_once_it_stops_counting(): void
    {
        $this->assertNotContains('can_manage_calendar', Permission::notOffered());

        config(['access.by_permission' => ['calendar']]);
        $this->assertContains('can_manage_calendar', Permission::notOffered());
    }

    public function test_every_rule_and_new_permission_has_a_name_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            foreach ([...array_column(AccessRules::RULES, 'permission'), ...AccessRules::notInEffectYet()] as $name) {
                foreach (['label', 'description'] as $part) {
                    $this->assertNotEmpty(trans('permissions.items', [], $locale)[$name][$part] ?? null, "$locale $name $part");
                }
            }
        }
    }
}
