<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\Topic;
use App\Models\User;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** People always see what happened, once, and can undo a delete. */
class FlashMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
    }

    public function test_every_type_of_message_is_shown_once_and_as_plain_text(): void
    {
        $this->actingAs($this->userWithRole('super admin'));

        foreach (['success', 'error', 'warning', 'info'] as $type) {
            foreach (['dashboard', 'city.index', 'users.index', 'workgroup.index', 'committee-reports.index', 'forms.index'] as $page) {
                $response = $this->withSession([$type => 'Hello <b>there</b>'])->get(route($page))->assertOk();
                $notices = $this->notices($response);

                $this->assertCount(1, $notices, "$type on $page");
                $this->assertSame($type, $notices[0]->getAttribute('data-type'));
                $this->assertSame('Hello <b>there</b>', trim($notices[0]->querySelector('.na-notice-text')->textContent));
                $this->assertSame(1, substr_count($response->getContent(), 'Hello &lt;b&gt;'), "$type repeated on $page");
                $this->flushSession();
            }
        }
    }

    public function test_nothing_is_shown_when_nothing_happened(): void
    {
        $this->actingAs($this->userWithRole('super admin'));

        $this->assertCount(0, $this->notices($this->get(route('dashboard'))));
        $this->assertCount(0, $this->notices($this->withSession(['undo_url' => '/x'])->get(route('dashboard'))));
    }

    public function test_deleting_a_group_offers_undo_and_undo_restores_it(): void
    {
        $this->actingAs($this->userWithRole('super admin'));
        $group = $this->meeting()->group;

        $page = $this->followRedirects($this->delete(route('group.destroy', $group->id)));
        $this->assertSoftDeleted($group);
        $undo = $this->undoForm($page);
        $this->assertSame(route('group.restore', $group->id), $undo->getAttribute('action'));

        $page = $this->followRedirects($this->post($undo->getAttribute('action')));
        $this->assertNotSoftDeleted($group);
        $this->assertStringContainsString(__('messages.flash.undo.restored_success'), $this->notices($page)[0]->textContent);
    }

    public function test_a_gsr_sees_the_message_and_undo_on_their_group_page(): void
    {
        $gsr = $this->userWithRole('gsr');
        $meeting = $this->meeting($gsr);
        $this->actingAs($gsr);

        $page = $this->followRedirects($this->delete(route('meeting.destroy', $meeting->id)));

        $this->assertStringContainsString(__('messages.meeting_deleted_success'), $this->notices($page)[0]->textContent);
        $this->post($this->undoForm($page)->getAttribute('action'))->assertRedirect();
        $this->assertNotSoftDeleted($meeting);
    }

    public function test_a_message_is_not_repeated_on_the_next_page(): void
    {
        $this->actingAs($this->userWithRole('super admin'));
        $meeting = $this->meeting();
        $this->delete(route('meeting.destroy', $meeting->id));

        $this->assertCount(1, $this->notices($this->get(route('dashboard'))));
        $this->assertCount(0, $this->notices($this->get(route('dashboard'))));
    }

    public function test_dashboard_pages_leave_messages_to_the_layout(): void
    {
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (str_contains($file->getContents(), '<x-layout')) {
                $this->assertDoesNotMatchRegularExpression("/session\('(success|error|warning)'\)/", $file->getContents(), $file->getRelativePathname().' would show the message twice.');
            }
        }
    }

    public function test_message_rules_in_javascript(): void
    {
        $result = Process::path(base_path())->run(['node', '--test', 'tests/js/notify.test.mjs']);

        $this->assertTrue($result->successful(), $result->output().$result->errorOutput());
    }

    /** @return list<Element> */
    private function notices(TestResponse $response): array
    {
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);

        return iterator_to_array($page->querySelectorAll('#na-notices > .na-notice'));
    }

    private function undoForm(TestResponse $response): Element
    {
        $form = $this->notices($response)[0]->querySelector('form.na-notice-undo');
        $this->assertNotNull($form, 'The message has no Undo.');

        return $form;
    }

    private function userWithRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);

        return User::factory()->create()->assignRole($role);
    }

    private function meeting(?User $gsr = null): Meeting
    {
        $day = Day::create(['ar_name' => 'السبت', 'en_name' => 'Saturday']);
        $body = ServiceBody::create([
            'ar_name' => 'منطقة', 'en_name' => 'Area', 'day_id' => $day->id,
            'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'Cairo',
        ]);
        $city = City::create(['ar_name' => 'القاهرة', 'en_name' => 'Cairo']);
        $neighborhood = Neighborhood::create(['ar_name' => 'المعادي', 'en_name' => 'Maadi', 'city_id' => $city->id]);
        $group = Group::create([
            'ar_name' => 'مجموعة الأمل', 'en_name' => 'Hope Group', 'ar_gsr_name' => 'أ', 'en_gsr_name' => 'A',
            'phone' => '+201000000000', 'location' => 'Cairo', 'ar_address' => 'المعادي', 'en_address' => 'Maadi',
            'service_body_id' => $body->id, 'neighborhood_id' => $neighborhood->id,
            'user_id' => ($gsr ?? User::factory()->create())->id, 'group_type' => 'in_person',
        ]);

        return Meeting::create([
            'group_id' => $group->id, 'day_id' => $day->id,
            'topic_id' => Topic::create(['ar_name' => 'مفتوح', 'en_name' => 'Open'])->id,
            'start_time' => '18:00', 'end_time' => '19:00', 'type' => 'open', 'lang' => 'arabic', 'status' => 'available',
        ]);
    }
}
