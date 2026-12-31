<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Neighborhood;
use App\Models\Permission;
use App\Models\ServiceBody;
use App\Models\Transaction;
use App\Models\User;
use App\Services\UserAccess;
use App\Support\RoleCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Laravel\Socialite\Facades\Socialite;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserAccessSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed migrations cache the roles table's columns before the new one
        // exists. Real requests start fresh, so start fresh here too.
        (new \ReflectionProperty(Model::class, 'guardableColumns'))->setValue(null, []);

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        foreach ([...RoleCatalog::PROTECTED, 'Form Builder'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->admin = $this->userWith('super admin');
    }

    private function userWith(string ...$roles): User
    {
        $user = User::factory()->create();
        $user->assignRole($roles);

        return $user;
    }

    private function groupOwnedBy(User $user): Group
    {
        $day = Day::first() ?? Day::create(['ar_name' => 'السبت', 'en_name' => 'Saturday']);
        $body = ServiceBody::create([
            'en_name' => 'SB', 'ar_name' => 'SB', 'description' => 'D', 'type' => 'rsc', 'day_id' => $day->id,
            'date' => '2026-06-01', 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'location' => 'L',
        ]);
        $city = City::create(['ar_name' => 'القاهرة', 'en_name' => 'Cairo']);
        $area = Neighborhood::create(['ar_name' => 'حي', 'en_name' => 'Area', 'city_id' => $city->id]);

        return Group::create([
            'ar_name' => 'مجموعة', 'en_name' => 'Group', 'ar_gsr_name' => 'م', 'en_gsr_name' => 'G', 'user_id' => $user->id,
            'phone' => '0100', 'location' => 'L', 'ar_address' => 'ع', 'en_address' => 'A', 'group_type' => 'open',
            'service_body_id' => $body->id, 'neighborhood_id' => $area->id, 'capacity' => 10,
        ]);
    }

    private function azureReturns(string $email): void
    {
        $azure = Mockery::mock('Laravel\Socialite\Two\User');
        $azure->shouldReceive('getEmail')->andReturn($email);
        $azure->shouldReceive('getName')->andReturn('Name');
        $azure->shouldReceive('getUser')->andReturn([]);
        $provider = Mockery::mock('Laravel\Socialite\Contracts\Provider');
        $provider->shouldReceive('stateless')->andReturnSelf();
        $provider->shouldReceive('user')->andReturn($azure);
        $provider->shouldReceive('userFromToken')->andReturn($azure);
        Socialite::shouldReceive('driver')->with('azure')->andReturn($provider);
    }

    public function test_user_who_owns_a_group_cannot_be_deleted_anywhere(): void
    {
        $gsr = $this->userWith('gsr');
        $group = $this->groupOwnedBy($gsr);
        $this->actingAs($this->admin);

        $check = $this->getJson(route('users.delete_check', $gsr))->assertOk()->assertJson(['can_deactivate' => true]);
        $this->assertStringContainsString(__('access.records.groups').': 1', $check->json('problem'));

        $this->deleteJson(route('users.destroy', $gsr))->assertUnprocessable();
        $this->delete(route('users.destroy', $gsr))->assertSessionHas('error');
        $other = $this->userWith('gsr');
        $this->post(route('users.bulk_action'), ['action' => 'delete', 'user_ids' => [$other->id, $gsr->id]])->assertSessionHas('error');
        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/v1/users/{$gsr->id}")->assertUnprocessable();

        // Even a group already in the bin would be lost for good.
        $group->delete();
        $this->deleteJson(route('users.destroy', $gsr))->assertUnprocessable();

        $this->assertNotNull($gsr->fresh());
        $this->assertNotNull($other->fresh());
        $this->assertSame(1, DB::table('groups')->count());
    }

    public function test_every_cascading_table_is_covered_by_the_check(): void
    {
        $cascading = collect(Schema::getTableListing(schemaQualified: false))
            ->flatMap(fn (string $table) => collect(Schema::getForeignKeys($table))
                ->filter(fn (array $key) => $key['foreign_table'] === 'users' && strtolower($key['on_delete']) === 'cascade')
                ->map(fn () => $table))
            ->reject(fn (string $table) => $table === 'legacy_role_user')
            ->unique()->sort()->values()->all();

        $covered = array_keys((new \ReflectionClassConstant(UserAccess::class, 'OWNED'))->getValue());

        $this->assertSame([], array_values(array_diff($cascading, $covered)));
        foreach (['en', 'ar'] as $locale) {
            foreach ([...$covered, 'meetings', 'agendas', 'literature_requests'] as $table) {
                $this->assertArrayHasKey($table, trans('access.records', [], $locale));
            }
        }
    }

    public function test_user_who_owns_nothing_can_still_be_deleted(): void
    {
        $user = $this->userWith('gsr');

        $this->actingAs($this->admin)->deleteJson(route('users.destroy', $user))->assertOk();

        $this->assertNull($user->fresh());
    }

    #[DataProvider('roles')]
    public function test_active_users_of_every_role_keep_working(string $role): void
    {
        $user = $this->userWith($role);

        $this->assertNotSame(401, $this->actingAs($user)->get(route('dashboard'))->status());
        $this->assertAuthenticatedAs($user);
    }

    public static function roles(): array
    {
        return array_combine(RoleCatalog::PROTECTED, array_map(fn ($role) => [$role], RoleCatalog::PROTECTED));
    }

    public function test_everyone_counts_as_active_before_the_migration_has_run(): void
    {
        Schema::table('users', fn ($table) => $table->dropColumn('deactivated_at'));
        $user = $this->userWith('gsr');
        $token = $user->createToken('mobile-app')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
        $this->azureReturns($user->email);
        $this->get('/login/microsoft/callback')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->actingAs($this->admin)->get(route('users.edit', $user))->assertOk();
        $this->getJson(route('users.index'))->assertOk();
    }

    public function test_deactivated_user_is_signed_out_and_reactivating_restores_access(): void
    {
        $user = $this->userWith('Committees');
        $token = $user->createToken('mobile-app')->plainTextToken;

        $this->actingAs($this->admin)->postJson(route('users.deactivate', $user))->assertOk();
        $this->assertTrue($user->fresh()->isDeactivated());
        $this->assertSame(0, $user->tokens()->count());
        $this->assertTrue($user->fresh()->hasRole('Committees'));

        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('frontend.home'));
        $this->assertGuest();
        $this->get(route('frontend.home'))->assertSee(__('access.account_deactivated'));
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();

        $this->actingAs($this->admin)->postJson(route('users.reactivate', $user))->assertOk();
        $this->actingAs($user->fresh())->get(route('frontend.home'));
        $this->assertAuthenticated();
    }

    public function test_existing_token_of_a_deactivated_user_is_refused(): void
    {
        $user = $this->userWith('gsr');
        $token = $user->createToken('mobile-app')->plainTextToken;
        $user->forceFill(['deactivated_at' => now()])->save();

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_deactivated_user_cannot_sign_in_on_web_or_mobile(): void
    {
        $user = $this->userWith('gsr');
        $user->forceFill(['deactivated_at' => now()])->save();
        $this->azureReturns($user->email);
        config(['services.azure.tenant' => '']);

        $this->get('/login/microsoft/callback')->assertRedirect(route('frontend.home'))->assertSessionHas('account_notice');
        $this->assertGuest();
        $this->assertStringContainsString('error=account_deactivated', $this->get('/auth/azure/callback')->headers->get('Location'));
        $this->postJson('/api/v1/auth/azure/login', ['access_token' => 'x'])->assertForbidden();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertNull($user->fresh()->last_login_at);
    }

    public function test_admins_cannot_lock_themselves_or_everyone_out(): void
    {
        $this->actingAs($this->admin);
        $save = fn (User $user, array $roles) => $this->put(route('users.update', $user), [
            'display_name' => 'Name', 'email' => $user->email, 'roles' => $roles,
        ]);

        $this->postJson(route('users.deactivate', $this->admin))->assertUnprocessable();
        $this->deleteJson(route('users.destroy', $this->admin))->assertUnprocessable();
        $save($this->admin, ['gsr'])->assertSessionHas('error');
        $this->assertTrue($this->admin->fresh()->hasRole('super admin'));

        // Another admin may be changed while an active one remains.
        $second = $this->userWith('super admin');
        $save($second, ['gsr'])->assertSessionHas('success');
        $this->assertFalse($second->fresh()->hasRole('super admin'));

        // A deactivated admin does not count as one who remains.
        $third = $this->userWith('super admin');
        $third->forceFill(['deactivated_at' => now()])->save();
        $access = app(UserAccess::class);
        $this->assertNotNull($access->deactivationProblem($this->admin->fresh(), null));
    }

    public function test_role_permission_change_applies_at_once_and_is_logged(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'manage store', 'guard_name' => 'web']);
        $role = Role::findByName('Form Builder');
        $user = $this->userWith('Form Builder');
        $this->assertFalse($user->can('manage store'));

        $this->actingAs($this->admin)
            ->post(route('roles.update-permissions', $role), ['permissions' => [(string) $permission->id]])
            ->assertSessionHas('success');
        $this->assertTrue(User::find($user->id)->can('manage store'));

        $log = Transaction::where('model', 'Role')->latest('id')->firstOrFail();
        $this->assertContains('manage store', $log->new_values['permissions']);
        $this->assertSame($this->admin->id, $log->user_id);

        // Switching everything off sends no list.
        $this->post(route('roles.update-permissions', $role))->assertSessionHas('success');
        $this->assertFalse(User::find($user->id)->can('manage store'));
    }

    public function test_user_access_change_is_logged_and_keeps_other_permissions(): void
    {
        Permission::firstOrCreate(['name' => 'approve literature requests', 'guard_name' => 'web']);
        $user = $this->userWith('ServiceBody');
        $user->givePermissionTo('approve literature requests');

        $this->actingAs($this->admin)->put(route('users.update', $user), [
            'display_name' => 'Name', 'email' => $user->email, 'roles' => ['ServiceBody', 'gsr'], 'permissions' => ['approve literature requests'],
            'service_body_id' => $this->groupOwnedBy($this->admin)->service_body_id,
        ])->assertSessionHas('success');

        $log = Transaction::where('model', 'User')->latest('id')->firstOrFail();
        $this->assertSame(['ServiceBody'], $log->old_values['roles']);
        $this->assertSame(['ServiceBody', 'gsr'], collect($log->new_values['roles'])->sort()->values()->all());
        $this->assertTrue($user->fresh()->hasDirectPermission('approve literature requests'));
    }

    public function test_role_can_be_created_and_its_description_saved(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('roles.store'), ['name' => 'Helper', 'description' => 'Helps'])->assertSessionHas('success');
        $role = Role::findByName('Helper');
        $this->assertSame('Helps', $role->description);

        $this->putJson(route('roles.update', $role), ['name' => 'Helper', 'description' => 'New'])->assertOk();
        $this->assertSame('New', $role->fresh()->description);
        $this->get(route('roles.index'))->assertOk()->assertSee('Helper')->assertSee('New');
    }

    public function test_roles_the_code_needs_and_roles_in_use_are_protected(): void
    {
        $this->actingAs($this->admin);
        Sanctum::actingAs($this->admin);

        foreach (RoleCatalog::PROTECTED as $name) {
            $role = Role::findByName($name, 'web');
            $this->deleteJson(route('roles.destroy', $role))->assertForbidden();
            $this->putJson(route('roles.update', $role), ['name' => 'Renamed'])->assertUnprocessable();
            $this->deleteJson("/api/v1/roles/{$role->id}")->assertUnprocessable();
            $this->putJson("/api/v1/roles/{$role->id}", ['name' => 'Renamed'])->assertUnprocessable();
            $this->assertNotNull(Role::where('name', $name)->first());
        }

        $custom = Role::findByName('Form Builder', 'web');
        $holder = $this->userWith('Form Builder');
        $this->deleteJson(route('roles.destroy', $custom))->assertForbidden();
        $holder->syncRoles([]);
        $this->deleteJson(route('roles.destroy', $custom))->assertOk();
    }

    public function test_permissions_can_be_read_but_not_changed(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'manage store', 'guard_name' => 'web']);
        $this->actingAs($this->admin);
        $list = route('permissions.index');

        $this->get($list)->assertOk();
        $this->get($list.'/create')->assertRedirect($list);
        $this->get($list.'/'.$permission->id)->assertRedirect($list);
        $this->delete($list.'/'.$permission->id)->assertStatus(405);
        $this->put($list.'/'.$permission->id, ['name' => 'x'])->assertStatus(405);

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/v1/permissions')->assertOk();
        $this->postJson('/api/v1/permissions', ['name' => 'x'])->assertForbidden();
        $this->deleteJson("/api/v1/permissions/{$permission->id}")->assertForbidden();
        $this->putJson("/api/v1/permissions/{$permission->id}", ['name' => 'x'])->assertForbidden();
        $this->assertSame('manage store', $permission->fresh()->name);
    }

    public function test_only_super_admins_reach_the_new_actions(): void
    {
        $target = $this->userWith('gsr');

        foreach (array_diff(RoleCatalog::PROTECTED, ['super admin']) as $role) {
            $this->actingAs($this->userWith($role));
            $this->postJson(route('users.deactivate', $target))->assertForbidden();
            $this->getJson(route('users.delete_check', $target))->assertForbidden();
        }
        $this->assertFalse($target->fresh()->isDeactivated());
    }
}
