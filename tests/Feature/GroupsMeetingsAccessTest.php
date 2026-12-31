<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ChangeRequestController;
use App\Models\User;
use App\Services\QuickSearch;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\GroupAccessTestCase;

/**
 * What each role can do with groups, meetings, service bodies, places and
 * change requests, recorded on 31 December 2026 before permissions replace
 * role names there. It describes what the site does, not what it should do: a
 * failure means someone gained or lost access.
 */
class GroupsMeetingsAccessTest extends GroupAccessTestCase
{
    protected const CONTROLLERS = '/\\\\((Group|GroupMeetings|Meeting|MeetingFilter|MeetingExport|DirectOnlineGroup|ServiceBodyMap|City|Neighborhood|Topic|Day|Option|ScMeeting|Search)Controller(@|$)|ServiceBodyController@(?!agendas|exportAgendasPdf)|ChangeRequestController@(?!update$))/';

    protected const CAN = [
        'group.index' => [
            'nothing' => self::SIGNED_IN,
            'nothing | other' => self::RSC,
            'group | own' => self::GSR_OR_RSC,
            'group | body' => self::RSC,
            'group | other' => self::RSC,
            'service body | own' => self::SERVICE_BODY_OR_RSC,
            'service body | other' => self::RSC,
        ],
        'group.create' => ['nothing' => self::SUPER_ADMIN],
        'group.store' => ['nothing' => self::SUPER_ADMIN],
        'group.show' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SERVICE_BODY,
            'service body | other' => self::SUPER_ADMIN,
        ],
        'group.edit' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
        ],
        'group.destroy' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::SUPER_ADMIN,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
        ],
        'group.restore' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::SUPER_ADMIN,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
        ],
        'group.meetings.edit' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::SUPER_ADMIN,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
        ],
        'group.meetings.update' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::SUPER_ADMIN,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
        ],
        'api.v1.groups.destroy' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::SUPER_ADMIN,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
        ],
        'group.update' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
            'group | own, handed over' => self::SUPER_ADMIN,
        ],
        'api.v1.groups.update' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
            'group | own, handed over' => self::SUPER_ADMIN,
        ],
        'api.v1.groups.index' => ['nothing' => self::ANYONE],
        'api.v1.groups.show' => ['nothing' => self::ANYONE],
        'api.v1.groups.store' => ['nothing' => self::SUPER_ADMIN],
        'meeting.index' => ['nothing' => self::RSC],
        'meeting.create' => ['nothing' => self::GSR],
        'meeting.store' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
            'nothing | online' => self::SUPER_ADMIN,
            'group | online' => self::SUPER_ADMIN,
        ],
        'api.v1.meetings.store' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
        ],
        'meeting.edit' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
            'nothing | online' => self::SUPER_ADMIN,
            'group | online' => self::SUPER_ADMIN,
        ],
        'meeting.destroy' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
            'nothing | online' => self::SUPER_ADMIN,
            'group | online' => self::SUPER_ADMIN,
        ],
        'meeting.restore' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
            'nothing | online' => self::SUPER_ADMIN,
            'group | online' => self::SUPER_ADMIN,
        ],
        'api.v1.meetings.destroy' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
            'nothing | online' => self::SUPER_ADMIN,
            'group | online' => self::SUPER_ADMIN,
        ],
        'meeting.update' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
            'nothing | online' => self::SUPER_ADMIN,
            'group | online' => self::SUPER_ADMIN,
            'group | own, moved' => self::SUPER_ADMIN,
        ],
        'api.v1.meetings.update' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
            'service body | other' => self::SUPER_ADMIN,
            'group | own, moved' => self::SUPER_ADMIN,
        ],
        'api.v1.meetings.index' => ['nothing' => self::ANYONE],
        'api.v1.meetings.show' => ['nothing' => self::ANYONE],
        'direct-online-group.index' => ['nothing' => self::RSC],
        'direct-online-group.create' => ['nothing' => self::RSC],
        'direct-online-group.store' => ['nothing' => self::RSC],
        'direct-online-group.show' => ['nothing' => self::RSC],
        'direct-online-group.edit' => ['nothing' => self::RSC],
        'direct-online-group.update' => ['nothing' => self::RSC],
        'direct-online-group.destroy' => ['nothing' => self::RSC],
        'direct-online-group.restore' => ['nothing' => self::RSC],
        'api.v1.direct-online-groups.index' => ['nothing' => self::ANYONE],
        'api.v1.direct-online-groups.show' => ['nothing' => self::ANYONE],
        'api.v1.direct-online-groups.store' => ['nothing' => self::RSC],
        'api.v1.direct-online-groups.update' => ['nothing' => self::RSC],
        'api.v1.direct-online-groups.destroy' => ['nothing' => self::RSC],
        'serviceBody.index' => ['nothing' => self::RSC],
        'serviceBody.create' => ['nothing' => self::SUPER_ADMIN],
        'serviceBody.store' => ['nothing' => self::SUPER_ADMIN],
        'serviceBody.edit' => ['nothing' => self::SUPER_ADMIN],
        'serviceBody.update' => ['nothing' => self::SUPER_ADMIN],
        'serviceBody.destroy' => ['nothing' => self::SUPER_ADMIN],
        'serviceBody.map' => ['nothing' => self::RSC],
        'frontend.service_bodies.map' => ['nothing' => self::ANYONE],
        'api.service_bodies.map_data' => ['nothing' => self::ANYONE],
        'city.index' => ['nothing' => self::RSC],
        'city.create' => ['nothing' => self::SUPER_ADMIN],
        'city.store' => ['nothing' => self::SUPER_ADMIN],
        'city.edit' => ['nothing' => self::SUPER_ADMIN],
        'city.update' => ['nothing' => self::SUPER_ADMIN],
        'city.destroy' => ['nothing' => self::SUPER_ADMIN],
        'neighborhood.index' => ['nothing' => self::RSC],
        'neighborhood.create' => ['nothing' => self::SUPER_ADMIN],
        'neighborhood.store' => ['nothing' => self::SUPER_ADMIN],
        'neighborhood.edit' => ['nothing' => self::SUPER_ADMIN],
        'neighborhood.update' => ['nothing' => self::SUPER_ADMIN],
        'neighborhood.destroy' => ['nothing' => self::SUPER_ADMIN],
        'topic.index' => ['nothing' => self::RSC],
        'topic.create' => ['nothing' => self::SUPER_ADMIN],
        'topic.store' => ['nothing' => self::SUPER_ADMIN],
        'topic.edit' => ['nothing' => self::SUPER_ADMIN],
        'topic.update' => ['nothing' => self::SUPER_ADMIN],
        'topic.destroy' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.service-bodies.index' => ['nothing' => self::ANYONE],
        'api.v1.service-bodies.show' => ['nothing' => self::ANYONE],
        'api.v1.service-bodies.store' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.service-bodies.update' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.service-bodies.destroy' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.cities.index' => ['nothing' => self::ANYONE],
        'api.v1.cities.show' => ['nothing' => self::ANYONE],
        'api.v1.cities.store' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.cities.update' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.cities.destroy' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.neighborhoods.index' => ['nothing' => self::ANYONE],
        'api.v1.neighborhoods.show' => ['nothing' => self::ANYONE],
        'api.v1.neighborhoods.store' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.neighborhoods.update' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.neighborhoods.destroy' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.days.index' => ['nothing' => self::ANYONE],
        'api.v1.days.show' => ['nothing' => self::ANYONE],
        'api.v1.days.store' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.days.update' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.days.destroy' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.topics.index' => ['nothing' => self::ANYONE],
        'api.v1.topics.show' => ['nothing' => self::ANYONE],
        'api.v1.topics.store' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.topics.update' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.topics.destroy' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.options.index' => ['nothing' => self::ANYONE],
        'api.v1.options.show' => ['nothing' => self::ANYONE],
        'api.v1.options.store' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.options.update' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.options.destroy' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.sc-meetings.index' => ['nothing' => self::ANYONE],
        'api.v1.sc-meetings.show' => ['nothing' => self::ANYONE],
        'api.v1.sc-meetings.store' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.sc-meetings.update' => ['nothing' => self::SUPER_ADMIN],
        'api.v1.sc-meetings.destroy' => ['nothing' => self::SUPER_ADMIN],
        'frontend.meetings' => ['nothing' => self::ANYONE],
        'exportMeetingsToCSV' => ['nothing' => self::ANYONE],
        'exportMeetingsToPDF' => ['nothing' => self::ANYONE],
        'meetings.export.wizard' => ['nothing' => self::ANYONE],
        'meetings.export.download' => ['nothing' => self::ANYONE],
        'meetings.contact' => ['nothing' => self::ANYONE],
        'meetings.group.contact' => ['nothing' => self::ANYONE],
        'searches.city' => ['nothing' => self::ANYONE],
        'searches.meeting' => ['nothing' => self::ANYONE],
        'change-requests.index' => [
            'nothing' => self::SIGNED_IN,
            'nothing | own' => self::SIGNED_IN,
            'nothing | other' => self::SUPER_ADMIN,
        ],
        'api.v1.change-requests.index' => [
            'nothing' => self::SIGNED_IN,
            'nothing | own' => self::SIGNED_IN,
            'nothing | other' => self::SUPER_ADMIN,
        ],
        'change-requests.create' => ['nothing' => self::SIGNED_IN],
        'change-requests.store' => ['nothing' => self::SIGNED_IN],
        'api.v1.change-requests.store' => ['nothing' => self::SIGNED_IN],
        'change-requests.show' => [
            'nothing | own' => self::SIGNED_IN,
            'nothing | other' => self::SUPER_ADMIN,
        ],
        'change-requests.download-attachment' => [
            'nothing | own' => self::SIGNED_IN,
            'nothing | other' => self::SUPER_ADMIN,
        ],
        'change-requests.update-status' => [
            'nothing | own' => self::SUPER_ADMIN,
            'nothing | other' => self::SUPER_ADMIN,
        ],
        'api.v1.change-requests.show' => [
            'nothing | own' => self::SIGNED_IN,
            'nothing | other' => self::SUPER_ADMIN,
        ],
        'PATCH api/v1/change-requests/{changeRequest}/status' => [
            'nothing | own' => self::SUPER_ADMIN,
            'nothing | other' => self::SUPER_ADMIN,
        ],
        'api.v1.change-requests.destroy' => [
            'nothing | own' => self::SIGNED_IN,
            'nothing | other' => self::SUPER_ADMIN,
            'nothing | own, completed' => self::SUPER_ADMIN,
        ],
    ];

    /** @var array<string, string> person => links in the side menu, whatever group or service body they have */
    protected const MENU = [
        'super admin' => 'groups, online groups, meetings, map, service bodies, cities, areas, topics, change requests',
        'gsr' => 'groups',
        'Committees' => 'change requests',
        'ServiceBody' => 'groups, change requests',
        'rsc' => 'groups, online groups, meetings, map, service bodies, cities, areas, topics',
        self::AGENDA_WRITER => 'groups, change requests',
    ];

    /** @var array<string, array<string, string>> position => person => groups found by the dashboard search, nobody else finds any */
    protected const FOUND = [
        'nothing' => ['super admin' => 'ZZBODY, ZZONLINE, ZZOTHER, ZZOWN', 'rsc' => 'ZZONLINE'],
        'group' => ['super admin' => 'ZZBODY, ZZONLINE, ZZOTHER, ZZOWN', 'gsr' => 'ZZOWN', 'rsc' => 'ZZONLINE'],
        'service body' => ['super admin' => 'ZZBODY, ZZONLINE, ZZOTHER, ZZOWN', 'ServiceBody' => 'ZZBODY, ZZOWN', 'rsc' => 'ZZONLINE', self::AGENDA_WRITER => 'ZZBODY, ZZOWN'],
    ];

    /** Nothing here asks for a permission yet: holding all of them is the same as having no role. */
    public function test_no_permission_opens_anything_by_itself(): void
    {
        $this->assertSame([], $this->openedBy(...Permission::pluck('name')->all()));
    }

    /** The app's address for editing a change request has no code behind it, so nobody can use it. */
    public function test_a_change_request_cannot_be_edited_from_the_app(): void
    {
        $this->assertFalse(method_exists(ChangeRequestController::class, 'update'));
    }

    public function test_the_menu_links_each_role_sees(): void
    {
        $this->assertSame(array_fill_keys(['nothing', 'group', 'service body'], static::MENU), $this->menu([
            'groups' => route('group.index'), 'online groups' => route('direct-online-group.index'), 'meetings' => route('meeting.index'),
            'map' => route('serviceBody.map'), 'service bodies' => route('serviceBody.index'), 'cities' => route('city.index'),
            'areas' => route('neighborhood.index'), 'topics' => route('topic.index'), 'change requests' => route('change-requests.index'),
        ]));
    }

    public function test_the_groups_each_role_finds_in_the_dashboard_search(): void
    {
        $found = [];
        foreach (['nothing', 'group', 'service body'] as $position) {
            foreach ($this->people as $person => $id) {
                DB::beginTransaction();
                $this->place(User::findOrFail($id), $position);
                $names = array_column((new QuickSearch(User::findOrFail($id)))->find('ZZ'), 'title');
                sort($names);
                $found[$position][$person] = implode(', ', $names);
                DB::rollBack();
            }
        }

        $this->assertSame(static::FOUND, array_map(array_filter(...), $found));
    }
}
