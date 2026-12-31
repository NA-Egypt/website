<?php

namespace Tests\Feature;

use App\Models\Day;
use App\Models\Permission;
use App\Models\ServiceBody;
use App\Models\User;
use App\Support\RoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserFormTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ServiceBody $body;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        foreach ([...RoleCatalog::PROTECTED, 'Form Builder'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        foreach (['create sb agenda', 'edit sb agenda', 'delete sb agenda', 'manage store', ...Permission::NO_EFFECT] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $day = Day::first() ?? Day::create(['ar_name' => 'السبت', 'en_name' => 'Saturday']);
        $this->body = ServiceBody::create([
            'en_name' => 'North Area', 'ar_name' => 'منطقة الشمال', 'description' => 'D', 'type' => 'rsc', 'day_id' => $day->id,
            'date' => '2026-06-01', 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'location' => 'L',
        ]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super admin');
        $this->actingAs($this->admin);
    }

    /** @return array<string, mixed> */
    private function input(array $changes = []): array
    {
        return [...['display_name' => 'New Person', 'email' => 'new.person@example.test'], ...$changes];
    }

    public function test_service_body_roles_need_a_service_body(): void
    {
        foreach (RoleCatalog::NEEDS_SERVICE_BODY as $role) {
            $this->post(route('users.store'), $this->input(['roles' => [$role]]))->assertSessionHasErrors('service_body_id');
        }
        $this->assertFalse(User::where('email', 'new.person@example.test')->exists());

        $this->post(route('users.store'), $this->input([
            'roles' => ['ServiceBody'], 'service_body_id' => $this->body->id,
            'permissions' => ['create sb agenda', 'edit sb agenda'],
        ]))->assertSessionHasNoErrors()->assertSessionHas('success');

        $user = User::where('email', 'new.person@example.test')->firstOrFail();
        $this->assertSame($this->body->id, $user->service_body_id);
        $this->assertTrue($user->can('edit sb agenda'));
        $this->assertFalse($user->can('approve sb agenda'));
    }

    public function test_other_roles_are_not_blocked_by_a_missing_service_body_or_group(): void
    {
        foreach (['gsr', 'Committees', 'Workgroups', 'rsc'] as $i => $role) {
            $this->post(route('users.store'), $this->input(['email' => "p{$i}@example.test", 'roles' => [$role]]))
                ->assertSessionHasNoErrors()->assertSessionHas('success');
        }
    }

    public function test_permissions_the_form_hides_are_kept_and_shown_permissions_can_be_removed(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('approve literature requests', 'approve sb agenda', 'manage store');

        $this->get(route('users.edit', $user))->assertOk()
            ->assertDontSee('value="approve literature requests"', false)
            ->assertDontSee('value="approve sb agenda"', false)
            ->assertSee(__('user_form.kept'));

        $this->put(route('users.update', $user), $this->input(['roles' => ['Workgroups']]))->assertSessionHas('success');

        $this->assertEqualsCanonicalizing(['approve literature requests', 'approve sb agenda'], $user->fresh()->getDirectPermissions()->pluck('name')->all());
    }

    public function test_opening_and_saving_the_form_unchanged_changes_no_access(): void
    {
        foreach (RoleCatalog::PROTECTED as $role) {
            $user = User::factory()->create(['service_body_id' => $this->body->id]);
            $user->assignRole($role);
            $user->givePermissionTo('manage store', 'approve literature requests');

            $html = $this->get(route('users.edit', $user))->assertOk()->getContent();
            $dom = new \DOMDocument;
            @$dom->loadHTML($html);
            $xpath = new \DOMXPath($dom);
            $on = fn (string $name) => array_map(
                fn ($node) => $node->getAttribute('value'),
                iterator_to_array($xpath->query("//form[@id='user-form']//input[@name='{$name}[]'][@checked]"))
            );
            $selected = $xpath->query("//select[@name='service_body_id']/option[@selected]")->item(0);

            $this->put(route('users.update', $user), [
                'display_name' => 'Same', 'email' => $user->email, 'roles' => $on('roles'), 'permissions' => $on('permissions'),
                'service_body_id' => $selected?->getAttribute('value'),
            ])->assertSessionHas('success');

            $after = $user->fresh();
            $this->assertSame([$role], $after->getRoleNames()->all());
            $this->assertEqualsCanonicalizing(['manage store', 'approve literature requests'], $after->getDirectPermissions()->pluck('name')->all());
            $this->assertSame($this->body->id, (int) $after->getRawOriginal('service_body_id'));
        }
    }

    public function test_choices_survive_a_refused_save(): void
    {
        $user = User::factory()->create();
        $user->assignRole('gsr');

        $this->from(route('users.edit', $user))->followingRedirects()
            ->put(route('users.update', $user), $this->input(['roles' => ['ServiceBody'], 'permissions' => ['manage store']]))
            ->assertOk()
            ->assertSee(__('user_form.service_body_required'))
            ->assertSee('value="New Person"', false)
            ->assertSeeInOrder(['value="ServiceBody"', 'checked', '</label>'], false)
            ->assertSeeInOrder(['value="manage store"', 'checked', '</label>'], false);

        $this->assertSame(['gsr'], $user->fresh()->getRoleNames()->all());
    }

    public function test_unknown_permission_is_refused(): void
    {
        $this->post(route('users.store'), $this->input(['permissions' => ['no such thing']]))
            ->assertSessionHasErrors('permissions.0');
    }

    public function test_every_role_has_a_name_and_description_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            foreach ([...RoleCatalog::PROTECTED, 'Form Builder'] as $role) {
                $this->assertNotSame('', RoleCatalog::description($role));
                $this->assertArrayHasKey($role, trans('roles'));
            }
        }
        $this->assertSame('Custom', RoleCatalog::label('Custom'));
        $this->assertSame(array_keys(trans('user_form', [], 'en')), array_keys(trans('user_form', [], 'ar')));
    }
}
