<?php

namespace Tests\Feature;

use App\Models\Day;
use App\Models\ServiceBody;
use App\Models\ServiceBodyAgenda;
use App\Models\User;
use App\Services\ServiceBodyAgendaArchiver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceBodyAgendaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('storagebox');

        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);

        Role::firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'ServiceBody', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'rsc', 'guard_name' => 'web']);
    }

    protected function createServiceBody($attributes = [])
    {
        $day = Day::first() ?? Day::create(['ar_name' => 'السبت', 'en_name' => 'Saturday']);

        return ServiceBody::create(array_merge([
            'ar_name' => 'منطقة تجريبية',
            'en_name' => 'Test Service Body',
            'description' => 'Desc',
            'type' => 'rsc',
            'day_id' => $day->id,
            'date' => '2026-06-01',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'location' => 'Cairo',
        ], $attributes));
    }

    public function test_servicebody_user_can_see_own_drafts_and_others_released_approved_agendas_in_archive()
    {
        $sb1 = $this->createServiceBody(['ar_name' => 'المنطقة الأولى', 'en_name' => 'Service Body 1']);
        $sb2 = $this->createServiceBody(['ar_name' => 'المنطقة الثانية', 'en_name' => 'Service Body 2']);

        $user1 = User::factory()->create([
            'email' => 'rcm1@naegypt.org',
            'service_body_id' => $sb1->id,
        ]);
        $user1->assignRole('ServiceBody');

        // 1. Own draft agenda (should be visible to user1)
        $ownDraft = ServiceBodyAgenda::create([
            'service_body_id' => $sb1->id,
            'agenda_date' => now()->toDateString(),
            'meeting_date' => now()->format('Y-m-d'),
            'status' => 'draft',
            'body' => [['headline' => 'Own Draft', 'content' => 'Content']],
        ]);

        // 2. Other service body approved & released agenda (meeting_date is previous month 5th, released on 10th of previous month)
        // Today is e.g. 21st, so it's released and should be visible to user1
        $otherReleasedDate = now()->subMonth()->day(5)->format('Y-m-d');
        $otherReleased = ServiceBodyAgenda::create([
            'service_body_id' => $sb2->id,
            'agenda_date' => now()->subMonth()->toDateString(),
            'meeting_date' => $otherReleasedDate,
            'status' => 'approved',
            'body' => [['headline' => 'Other Released', 'content' => 'Content']],
        ]);

        // 3. Other service body draft agenda (should NOT be visible to user1)
        $otherDraft = ServiceBodyAgenda::create([
            'service_body_id' => $sb2->id,
            'agenda_date' => now()->toDateString(),
            'meeting_date' => now()->format('Y-m-d'),
            'status' => 'draft',
            'body' => [['headline' => 'Other Draft', 'content' => 'Content']],
        ]);

        // 4. Other service body approved but unreleased agenda (meeting on 15th of current month, released on 10th of next month)
        // Since today is current month, it is not released yet and should NOT be visible to user1
        $otherUnreleasedDate = now()->day(15)->format('Y-m-d');
        $otherUnreleased = ServiceBodyAgenda::create([
            'service_body_id' => $sb2->id,
            'agenda_date' => now()->toDateString(),
            'meeting_date' => $otherUnreleasedDate,
            'status' => 'approved',
            'body' => [['headline' => 'Other Unreleased', 'content' => 'Content']],
        ]);

        $this->actingAs($user1);

        $response = $this->get(route('service-body-agendas.archive'));
        $response->assertStatus(200);

        // Own draft must be visible in the archive tree JSON or HTML
        $response->assertSee($sb1->ar_name);
        $response->assertSee($ownDraft->meeting_date->format('Y-m-d'));

        // Other released approved agenda must be visible
        $response->assertSee($sb2->ar_name);
        $response->assertSee($otherReleased->meeting_date->format('Y-m-d'));

        // Other draft must NOT be visible (so its date should not be visible under SB2 name)
        $response->assertDontSee($sb2->ar_name.' - '.$otherDraft->meeting_date->format('Y-m-d'));

        // Other unreleased approved agenda must NOT be visible
        $response->assertDontSee($sb2->ar_name.' - '.$otherUnreleased->meeting_date->format('Y-m-d'));
    }

    public function test_user_with_create_permission_can_create_agenda()
    {
        $sb = $this->createServiceBody();
        $user = User::factory()->create(['service_body_id' => $sb->id]);
        $user->assignRole('ServiceBody');
        $createPerm = Permission::firstOrCreate(['name' => 'create sb agenda', 'guard_name' => 'web']);
        $user->givePermissionTo($createPerm);

        $this->actingAs($user);

        $response = $this->get(route('service-body-agendas.create'));
        $response->assertStatus(200);

        $response = $this->post(route('service-body-agendas.store'), [
            'meeting_date' => '2026-07-15',
            'sections' => [
                ['headline' => 'Section 1', 'content' => 'Content 1'],
            ],
            'status' => 'draft',
        ]);
        $response->assertRedirect(route('service-body-agendas.index'));
        $this->assertDatabaseHas('service_body_agendas', [
            'service_body_id' => $sb->id,
            'meeting_date' => '2026-07-15 00:00:00',
        ]);
    }

    public function test_user_without_create_permission_cannot_create_agenda()
    {
        $sb = $this->createServiceBody();
        $user = User::factory()->create(['service_body_id' => $sb->id]);
        $user->assignRole('ServiceBody');
        // No permissions given

        $this->actingAs($user);

        $response = $this->get(route('service-body-agendas.create'));
        $response->assertStatus(403);

        $response = $this->post(route('service-body-agendas.store'), [
            'meeting_date' => '2026-07-15',
            'sections' => [
                ['headline' => 'Section 1', 'content' => 'Content 1'],
            ],
            'status' => 'draft',
        ]);
        $response->assertStatus(403);
    }

    public function test_user_with_edit_permission_can_edit_draft_agenda()
    {
        $sb = $this->createServiceBody();
        $user = User::factory()->create(['service_body_id' => $sb->id]);
        $user->assignRole('ServiceBody');
        $editPerm = Permission::firstOrCreate(['name' => 'edit sb agenda', 'guard_name' => 'web']);
        $user->givePermissionTo($editPerm);

        $agenda = ServiceBodyAgenda::create([
            'service_body_id' => $sb->id,
            'agenda_date' => now()->toDateString(),
            'meeting_date' => '2026-07-15',
            'status' => 'draft',
            'body' => [['headline' => 'Section 1', 'content' => 'Content 1']],
        ]);

        $this->actingAs($user);

        $response = $this->get(route('service-body-agendas.edit', $agenda->id));
        $response->assertStatus(200);

        $response = $this->put(route('service-body-agendas.update', $agenda->id), [
            'meeting_date' => '2026-07-20',
            'sections' => [
                ['headline' => 'Updated Section', 'content' => 'Updated Content'],
            ],
            'status' => 'draft',
        ]);
        $response->assertRedirect(route('service-body-agendas.index'));
        $this->assertDatabaseHas('service_body_agendas', [
            'id' => $agenda->id,
            'meeting_date' => '2026-07-20 00:00:00',
        ]);
    }

    private function submittedAgenda(ServiceBody $sb, string $status = 'submitted'): ServiceBodyAgenda
    {
        return ServiceBodyAgenda::create([
            'service_body_id' => $sb->id,
            'agenda_date' => now()->toDateString(),
            'meeting_date' => '2026-07-15',
            'status' => $status,
            'body' => [['headline' => 'Section 1', 'content' => 'Content 1']],
        ]);
    }

    /** A service body member holding every agenda permission, approve included. */
    private function memberWithEveryAgendaPermission(ServiceBody $sb): User
    {
        $user = User::factory()->create(['service_body_id' => $sb->id]);
        $user->assignRole('ServiceBody');
        foreach (['create', 'edit', 'approve', 'delete'] as $action) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => "{$action} sb agenda", 'guard_name' => 'web']));
        }

        return $user;
    }

    private function agendaPayload(ServiceBody $sb, string $status): array
    {
        return [
            'service_body_id' => $sb->id,
            'meeting_date' => '2026-07-20',
            'sections' => [['headline' => 'Section 1', 'content' => 'Content 1']],
            'status' => $status,
        ];
    }

    public function test_service_body_member_cannot_approve_or_return_even_with_the_permission()
    {
        $sb = $this->createServiceBody();
        $agenda = $this->submittedAgenda($sb);
        $this->mock(ServiceBodyAgendaArchiver::class)->shouldNotReceive('archive');
        $this->actingAs($this->memberWithEveryAgendaPermission($sb));

        $this->post(route('service-body-agendas.approve', $agenda->id))->assertForbidden();
        $this->post(route('service-body-agendas.returnToDraft', $agenda->id))->assertForbidden();

        $this->assertEquals('submitted', $agenda->fresh()->status);
    }

    public function test_service_body_member_cannot_save_an_agenda_as_approved()
    {
        $sb = $this->createServiceBody();
        $draft = $this->submittedAgenda($sb, 'draft');
        $this->mock(ServiceBodyAgendaArchiver::class)->shouldNotReceive('archive');
        $this->actingAs($this->memberWithEveryAgendaPermission($sb));
        $approved = $this->agendaPayload($sb, 'approved');

        $this->post(route('service-body-agendas.store'), $approved)->assertSessionHasErrors('status');
        $this->put(route('service-body-agendas.update', $draft->id), $approved)->assertSessionHasErrors('status');
        $this->postJson('/api/v1/service-body-agendas', $approved)->assertUnprocessable();
        $this->putJson("/api/v1/service-body-agendas/{$draft->id}", $approved)->assertUnprocessable();

        $this->assertEquals('draft', $draft->fresh()->status);
        $this->assertSame(1, ServiceBodyAgenda::count());
    }

    public function test_service_body_member_can_still_draft_and_submit()
    {
        $sb = $this->createServiceBody();
        $draft = $this->submittedAgenda($sb, 'draft');
        $this->actingAs($this->memberWithEveryAgendaPermission($sb));

        $this->put(route('service-body-agendas.update', $draft->id), $this->agendaPayload($sb, 'submitted'))
            ->assertSessionHasNoErrors()->assertRedirect(route('service-body-agendas.index'));
        $this->assertEquals('submitted', $draft->fresh()->status);

        $this->postJson('/api/v1/service-body-agendas', $this->agendaPayload($sb, 'draft'))->assertCreated();
    }

    public function test_rsc_and_super_admin_can_approve_and_return_to_draft()
    {
        $sb = $this->createServiceBody();
        $this->mock(ServiceBodyAgendaArchiver::class)->shouldReceive('archive')->times(3);

        foreach (['rsc', 'super admin'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
            $user = User::factory()->create();
            $user->assignRole($role);
            $this->actingAs($user);

            $toApprove = $this->submittedAgenda($sb);
            $this->post(route('service-body-agendas.approve', $toApprove->id))->assertRedirect(route('service-body-agendas.index'));
            $this->assertEquals('approved', $toApprove->fresh()->status);

            $toReturn = $this->submittedAgenda($sb);
            $this->post(route('service-body-agendas.returnToDraft', $toReturn->id))->assertRedirect(route('service-body-agendas.index'));
            $this->assertEquals('draft', $toReturn->fresh()->status);
        }

        $this->post(route('service-body-agendas.store'), $this->agendaPayload($sb, 'approved'))->assertSessionHasNoErrors();
        $this->assertSame(3, ServiceBodyAgenda::where('status', 'approved')->count());
    }

    public function test_user_with_delete_permission_can_delete_draft_agenda()
    {
        $sb = $this->createServiceBody();
        $user = User::factory()->create(['service_body_id' => $sb->id]);
        $user->assignRole('ServiceBody');
        $deletePerm = Permission::firstOrCreate(['name' => 'delete sb agenda', 'guard_name' => 'web']);
        $user->givePermissionTo($deletePerm);

        $agenda = ServiceBodyAgenda::create([
            'service_body_id' => $sb->id,
            'agenda_date' => now()->toDateString(),
            'meeting_date' => '2026-07-15',
            'status' => 'draft',
            'body' => [['headline' => 'Section 1', 'content' => 'Content 1']],
        ]);

        $this->actingAs($user);

        $response = $this->delete(route('service-body-agendas.destroy', $agenda->id));
        $response->assertRedirect(route('service-body-agendas.index'));
        $this->assertSoftDeleted('service_body_agendas', ['id' => $agenda->id]);
    }
}
