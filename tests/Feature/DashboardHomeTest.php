<?php

namespace Tests\Feature;

use App\Models\ChangeRequest;
use App\Models\City;
use App\Models\CommitteeReport;
use App\Models\Day;
use App\Models\Group;
use App\Models\InventorySlip;
use App\Models\LiteratureRequest;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\ServiceBodyAgenda;
use App\Models\ServiceCommittee;
use App\Models\User;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use App\Notifications\InventorySlipPendingNotification;
use App\Services\MyTasks;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** People see the work waiting for them, only theirs, with links that open. */
class DashboardHomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('storagebox');
        Http::fake();
        Mail::fake();
        $this->travelTo('2026-06-12 10:00');
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
    }

    public function test_only_rsc_and_super_admins_are_asked_to_approve(): void
    {
        $this->sbAgenda($this->area(), 'submitted');
        $this->report($this->committee(), ['status' => 'submitted']);

        foreach (['rsc', 'super admin'] as $role) {
            $this->assertTasks(['sb_agendas_approve' => 1, 'reports_approve' => 1], $this->person($role));
        }
        // The FAC (service body) and others can see agendas, but approving is not their task.
        $fac = $this->person('ServiceBody', ['create sb agenda', 'edit sb agenda', 'delete sb agenda']);
        $fac->forceFill(['service_body_id' => ServiceBody::first()->id])->save();
        $this->assertTasks([], $fac);
        $this->assertTasks([], $this->person('Workgroups'));
    }

    public function test_finished_work_leaves_the_list(): void
    {
        $rsc = $this->person('rsc');
        $agenda = $this->sbAgenda($this->area(), 'submitted');
        $this->assertTasks(['sb_agendas_approve' => 1], $rsc);

        $agenda->update(['status' => 'approved']);
        $this->assertTasks([], $rsc);
        $this->actingAs($rsc->fresh())->get(route('dashboard'))->assertSee(__('messages.dashboard_home.all_done'));
    }

    public function test_a_committee_sees_its_own_drafts_and_deliveries(): void
    {
        $user = $this->person('Committees');
        $committee = $this->committee($user);
        $workgroup = ServiceCommittee::create(['ar_name' => 'مجموعة عمل', 'en_name' => 'WG', 'email' => 'wg@example.test', 'parent_id' => $committee->id]);
        $this->report($committee, ['review_notes' => 'Add the date']);
        $this->report($committee);
        $this->report($committee);
        $this->report($workgroup);
        $this->report($this->committee(), ['review_notes' => 'Not theirs']);
        $request = LiteratureRequest::create(['service_committee_id' => $committee->id, 'month' => now()->startOfMonth(), 'type' => 'committee', 'status' => 'dispatched']);
        InventorySlip::create(['slip_number' => 'IC-1', 'type' => 'issue_to_committee', 'service_committee_id' => $committee->id, 'literature_request_id' => $request->id, 'status' => 'transferred', 'issued_by' => $this->person('Lit User')->id]);

        $this->assertTasks(['reports_returned' => 1, 'reports_draft' => 2, 'workgroup_reports' => 1, 'delivery_confirm' => 1], $user);

        // The confirm button was never shown to the committee that received the delivery.
        $this->actingAs($user->fresh())->get(route('committee-literature.show', $request->id))
            ->assertSee(route('committee-literature.acknowledge', InventorySlip::first()->id));
    }

    public function test_a_service_body_sees_its_own_agendas_and_group_requests(): void
    {
        $area = $this->area();
        $user = $this->person('ServiceBody', ['edit sb agenda']);
        $user->forceFill(['service_body_id' => $area->id])->save();
        $this->sbAgenda($area, 'draft');
        $this->sbAgenda($this->area(), 'draft');
        LiteratureRequest::create(['service_body_id' => $area->id, 'group_id' => $this->group($area, User::factory()->create())->id, 'month' => now()->startOfMonth(), 'type' => 'group', 'status' => 'submitted']);

        $this->assertTasks(['sb_agendas_draft' => 1, 'literature_send' => 1], $user);

        LiteratureRequest::create(['service_body_id' => $area->id, 'month' => now()->startOfMonth(), 'type' => 'servicebody', 'status' => 'sent_to_committee']);
        $this->assertTasks(['sb_agendas_draft' => 1], $user);
    }

    public function test_a_gsr_sees_their_tasks_on_their_group_page(): void
    {
        $user = $this->person('gsr');
        $group = $this->group($this->area(), $user);
        LiteratureRequest::create(['service_body_id' => $group->service_body_id, 'group_id' => $group->id, 'month' => now()->startOfMonth(), 'type' => 'group', 'status' => 'draft', 'total_items_count' => 3]);

        $this->assertTasks(['group_agenda' => 1, 'cart_submit' => 1], $user);
        $page = $this->actingAs($user->fresh())->followingRedirects()->get(route('dashboard'))->assertOk();
        $this->assertCount(2, $this->all($page, '.my-task'));

        // After the cutoff day the cart is locked, and a sent agenda is done.
        $this->travelTo('2026-06-30 20:00');
        $group->agendas()->create(['agenda_date' => '2026-06-30', 'service_position' => 'GSR', 'recovery_atmosphere' => 'ok', 'trusted_servants' => 'ok', 'financial_issues' => 'ok']);
        $this->assertTasks([], $user);
    }

    public function test_the_literature_committee_and_whatsapp_volunteers_see_what_waits_for_them(): void
    {
        $lit = $this->person('Lit User');
        InventorySlip::create(['slip_number' => 'TR-1', 'type' => 'transfer_to_lit', 'status' => 'transferred', 'issued_by' => $lit->id]);
        InventorySlip::create(['slip_number' => 'TR-2', 'type' => 'transfer_to_lit', 'status' => 'received', 'issued_by' => $lit->id]);
        LiteratureRequest::create(['service_body_id' => $this->area()->id, 'month' => now()->startOfMonth(), 'type' => 'servicebody', 'status' => 'sent_to_committee']);
        $this->assertTasks(['slips_receive' => 1, 'literature_fulfil' => 1], $lit);

        foreach (['1' => 30, '2' => -5] as $phone => $minutes) {
            $chat = WhatsAppConversation::create(['jid' => "$phone@s.whatsapp.net", 'phone' => $phone, 'is_live_agent_mode' => true, 'live_agent_until' => now()->addMinutes($minutes), 'last_interaction_at' => now()]);
            WhatsAppMessage::create(['conversation_id' => $chat->id, 'message_id' => $phone, 'direction' => 'incoming', 'sender_type' => 'user', 'message_type' => 'text', 'body' => 'hi', 'status' => 'received']);
        }
        $this->assertTasks(['whatsapp_waiting' => 1], $this->person('Phoneline', ['view whatsapp chats', 'reply whatsapp messages']));
    }

    public function test_several_items_link_to_the_list(): void
    {
        $admin = $this->person('super admin');
        foreach (['pending', 'in_progress', 'completed'] as $status) {
            ChangeRequest::create(['user_id' => $admin->id, 'request_type' => 'other', 'subject' => 'x', 'description' => 'x', 'status' => $status]);
        }

        $this->assertTasks(['change_requests' => 2], $admin);
        $this->assertSame(route('change-requests.index'), MyTasks::for($admin->fresh())[0]['url']);
    }

    public function test_every_task_has_a_text_in_both_languages(): void
    {
        preg_match_all("/->add\('(\w+)'/", (string) file_get_contents(app_path('Services/MyTasks.php')), $keys);
        $this->assertNotEmpty($keys[1]);

        foreach (['ar', 'en'] as $locale) {
            $texts = trans('messages.dashboard_home.tasks', [], $locale);
            $this->assertEqualsCanonicalizing($keys[1], array_keys($texts));
        }
    }

    public function test_the_bell_shows_only_own_notifications_and_can_be_cleared(): void
    {
        config(['queue.default' => 'sync']);
        $lit = $this->person('Lit User');
        $slip = InventorySlip::create(['slip_number' => 'TR-9', 'type' => 'transfer_to_lit', 'status' => 'transferred', 'issued_by' => $lit->id]);
        $lit->notify(new InventorySlipPendingNotification($slip));

        $page = $this->actingAs($lit->fresh())->get(route('calendar.index'));
        $items = $this->all($page, '.bell-item');
        $this->assertCount(1, $items);
        $this->assertStringContainsString('TR-9', $items[0]->textContent);
        $this->assertStringNotContainsString('transfer_to_lit', $items[0]->textContent);
        $this->assertStringEndsWith('/slips/'.$slip->id, $items[0]->getAttribute('href'));
        $this->assertSame('1', $this->all($page, '.bell-count')[0]->textContent);

        $this->postJson($items[0]->getAttribute('data-read-url'))->assertOk()->assertJson(['unread_count' => 0]);
        $page = $this->actingAs($lit->fresh())->get(route('calendar.index'));
        $this->assertCount(0, $this->all($page, '.bell-count'));

        $other = $this->actingAs($this->person('Workgroups'))->get(route('calendar.index'));
        $this->assertCount(0, $this->all($other, '.bell-item'));
        $this->postJson(route('notifications.read', $lit->notifications()->first()->id))->assertNotFound();
    }

    /** @param  array<string, int>  $expected */
    private function assertTasks(array $expected, User $user): void
    {
        $tasks = MyTasks::for($user->fresh());
        $this->assertSame($expected, array_column($tasks, 'count', 'key'));

        foreach ($tasks as $task) {
            $this->actingAs($user->fresh())->get($task['url'])->assertOk();
        }
    }

    /** @return list<Element> */
    private function all(TestResponse $response, string $selector): array
    {
        return iterator_to_array(HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR)->querySelectorAll($selector));
    }

    /** @param  list<string>  $permissions */
    private function person(string $role, array $permissions = []): User
    {
        $user = User::factory()->create()->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }

        return $user;
    }

    private function area(): ServiceBody
    {
        $day = Day::firstOrCreate(['ar_name' => 'السبت', 'en_name' => 'Saturday']);

        return ServiceBody::create(['ar_name' => 'منطقة', 'en_name' => 'Area', 'day_id' => $day->id, 'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'Cairo']);
    }

    private function committee(?User $user = null): ServiceCommittee
    {
        $user ??= User::factory()->create();

        return ServiceCommittee::create(['ar_name' => 'لجنة '.$user->id, 'en_name' => 'Committee '.$user->id, 'user_id' => $user->id, 'email' => $user->email]);
    }

    private function group(ServiceBody $area, User $gsr): Group
    {
        $city = City::create(['ar_name' => 'القاهرة', 'en_name' => 'Cairo']);

        return Group::create([
            'ar_name' => 'مجموعة الأمل', 'en_name' => 'Hope', 'ar_gsr_name' => 'أ', 'en_gsr_name' => 'A', 'phone' => '+201000000000',
            'location' => 'Cairo', 'ar_address' => 'المعادي', 'en_address' => 'Maadi', 'service_body_id' => $area->id, 'user_id' => $gsr->id, 'group_type' => 'in_person',
            'neighborhood_id' => Neighborhood::create(['ar_name' => 'المعادي', 'en_name' => 'Maadi', 'city_id' => $city->id])->id,
        ]);
    }

    private function sbAgenda(ServiceBody $area, string $status): ServiceBodyAgenda
    {
        return ServiceBodyAgenda::create(['service_body_id' => $area->id, 'agenda_date' => now(), 'meeting_date' => now(), 'body' => [['headline' => 'a', 'content' => 'b']], 'status' => $status]);
    }

    /** @param  array<string, mixed>  $fields */
    private function report(ServiceCommittee $committee, array $fields = []): CommitteeReport
    {
        return CommitteeReport::create([
            'service_committee_id' => $committee->id, 'meeting_date' => now(), 'meeting_day_description' => 'Friday', 'report_date' => now(),
            'body' => json_encode([['headline' => 'a', 'content' => 'b']]), 'status' => 'draft', ...$fields,
        ]);
    }
}
