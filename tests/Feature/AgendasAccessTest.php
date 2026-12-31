<?php

namespace Tests\Feature;

use Spatie\Permission\Models\Permission;
use Tests\Support\GroupAccessTestCase;

/**
 * What each role can do with the agendas of groups and of service bodies,
 * recorded on 31 December 2026 before permissions replace role names there. It
 * describes what the site does, not what it should do: a failure means someone
 * gained or lost access.
 *
 * "approved" is not released yet, "released" is. "file" is an old agenda kept
 * only as a file in the archive.
 */
class AgendasAccessTest extends GroupAccessTestCase
{
    protected const CONTROLLERS = '/\\\\((Agenda|ServiceBodyAgenda|ServiceBodyAgendaGuide)Controller(@|$)|ServiceBodyController@(agendas|exportAgendasPdf))/';

    protected const AGENDA_WRITERS = ['super admin', 'rsc', self::AGENDA_WRITER];

    protected const GSR_SERVICE_BODY_OR_RSC = ['super admin', 'gsr', 'ServiceBody', 'rsc', self::AGENDA_WRITER];

    /** The service body role sees the agendas of its service body, so it is refused without one. */
    protected const ALL_BUT_SERVICE_BODY = ['super admin', 'gsr', 'Committees', 'Phoneline', 'rsc', 'Form Builder', 'Store Manager', 'Lit User', 'Treasurer', 'Workgroups', 'no role'];

    protected const CAN = [
        'agenda.create' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SERVICE_BODY,
            'service body | other' => self::SUPER_ADMIN,
        ],
        'agenda.store' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::GSR,
            'group | body' => self::SUPER_ADMIN,
            'group | other' => self::SUPER_ADMIN,
            'service body | own' => self::SERVICE_BODY,
            'service body | other' => self::SUPER_ADMIN,
        ],
        'agenda.show' => [
            'nothing | other' => self::RSC,
            'group | own' => self::GSR_OR_RSC,
            'group | body' => self::RSC,
            'group | other' => self::RSC,
            'service body | own' => self::SERVICE_BODY_OR_RSC,
            'service body | other' => self::RSC,
        ],
        'agenda.exportPdf' => [
            'nothing | other' => self::RSC,
            'group | own' => self::GSR_OR_RSC,
            'group | body' => self::RSC,
            'group | other' => self::RSC,
            'service body | own' => self::SERVICE_BODY_OR_RSC,
            'service body | other' => self::RSC,
        ],
        'api.v1.agendas.store' => [
            'nothing | other' => self::RSC,
            'group | own' => self::GSR_OR_RSC,
            'group | body' => self::RSC,
            'group | other' => self::RSC,
            'service body | own' => self::SERVICE_BODY_OR_RSC,
            'service body | other' => self::RSC,
        ],
        'api.v1.agendas.update' => [
            'nothing | other' => self::RSC,
            'group | own' => self::GSR_OR_RSC,
            'group | body' => self::RSC,
            'group | other' => self::RSC,
            'service body | own' => self::SERVICE_BODY_OR_RSC,
            'service body | other' => self::RSC,
        ],
        'groups-agendas.archive' => [
            'nothing' => self::GSR_SERVICE_BODY_OR_RSC,
            'nothing | other' => self::SERVICE_BODY_OR_RSC,
            'group | own' => self::GSR_SERVICE_BODY_OR_RSC,
            'group | body' => self::SERVICE_BODY_OR_RSC,
            'group | other' => self::SERVICE_BODY_OR_RSC,
            'service body | own' => self::SERVICE_BODY_OR_RSC,
            'service body | other' => self::RSC,
        ],
        'groups-agendas.exportPdf' => [
            'nothing | other' => self::SERVICE_BODY_OR_RSC,
            'group | own' => self::GSR_SERVICE_BODY_OR_RSC,
            'group | body' => self::SERVICE_BODY_OR_RSC,
            'group | other' => self::SERVICE_BODY_OR_RSC,
            'service body | own' => self::SERVICE_BODY_OR_RSC,
            'service body | other' => self::RSC,
        ],
        'agenda.destroy' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
        ],
        'groups-agendas.bulk_delete' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
        ],
        'api.v1.agendas.destroy' => [
            'nothing | other' => self::SUPER_ADMIN,
            'group | own' => self::SUPER_ADMIN,
            'service body | own' => self::SUPER_ADMIN,
        ],
        'api.v1.agendas.index' => [
            'nothing' => self::SIGNED_IN,
            'nothing | other' => self::RSC,
            'group | own' => self::GSR_OR_RSC,
            'group | body' => self::RSC,
            'group | other' => self::RSC,
            'service body | own' => self::SERVICE_BODY_OR_RSC,
            'service body | other' => self::RSC,
        ],
        'api.v1.agendas.show' => [
            'nothing | other' => self::RSC,
            'group | own' => self::GSR_OR_RSC,
            'group | body' => self::RSC,
            'group | other' => self::RSC,
            'service body | own' => self::SERVICE_BODY_OR_RSC,
            'service body | other' => self::RSC,
        ],
        'serviceBody.agendas' => [
            'nothing | other' => self::RSC,
            'service body | own' => self::SERVICE_BODY_OR_RSC,
            'service body | other' => self::RSC,
        ],
        'serviceBody.agendas.exportPdf' => [
            'nothing | other' => self::RSC,
            'service body | own' => self::SERVICE_BODY_OR_RSC,
            'service body | other' => self::RSC,
        ],
        'service-body-agendas.index' => [
            'nothing' => self::ALL_BUT_SERVICE_BODY,
            'group' => self::ALL_BUT_SERVICE_BODY,
            'service body' => self::SIGNED_IN,
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'nothing | other, approved' => self::RSC,
            'nothing | other, released' => self::ALL_BUT_SERVICE_BODY,
            'service body | own, draft' => self::SERVICE_BODY_OR_RSC,
            'service body | own, submitted' => self::SERVICE_BODY_OR_RSC,
            'service body | own, approved' => self::SERVICE_BODY_OR_RSC,
            'service body | own, released' => self::SIGNED_IN,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'service body | other, approved' => self::RSC,
            'service body | other, released' => self::ALL_BUT_SERVICE_BODY,
            'group | own, draft' => self::RSC,
            'group | own, submitted' => self::RSC,
            'group | own, approved' => self::RSC,
            'group | own, released' => self::ALL_BUT_SERVICE_BODY,
        ],
        'service-body-agendas.archive' => [
            'nothing' => self::SIGNED_IN,
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'nothing | other, approved' => self::RSC,
            'nothing | other, released' => self::SIGNED_IN,
            'nothing | other, file' => self::SERVICE_BODY_OR_RSC,
            'service body | own, draft' => self::SERVICE_BODY_OR_RSC,
            'service body | own, submitted' => self::SERVICE_BODY_OR_RSC,
            'service body | own, approved' => self::SERVICE_BODY_OR_RSC,
            'service body | own, released' => self::SIGNED_IN,
            'service body | own, file' => self::SERVICE_BODY_OR_RSC,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'service body | other, approved' => self::RSC,
            'service body | other, released' => self::SIGNED_IN,
            'service body | other, file' => self::RSC,
            'group | own, draft' => self::RSC,
            'group | own, submitted' => self::RSC,
            'group | own, approved' => self::RSC,
            'group | own, released' => self::SIGNED_IN,
            'group | own, file' => self::SERVICE_BODY_OR_RSC,
        ],
        'api.v1.service-body-agendas.index' => [
            'nothing' => self::ANYONE,
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'nothing | other, approved' => self::RSC,
            'nothing | other, released' => self::ANYONE,
            'service body | own, draft' => self::SERVICE_BODY_OR_RSC,
            'service body | own, submitted' => self::SERVICE_BODY_OR_RSC,
            'service body | own, approved' => self::SERVICE_BODY_OR_RSC,
            'service body | own, released' => self::ANYONE,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'service body | other, approved' => self::RSC,
            'service body | other, released' => self::ANYONE,
            'group | own, draft' => self::RSC,
            'group | own, submitted' => self::RSC,
            'group | own, approved' => self::RSC,
            'group | own, released' => self::ANYONE,
        ],
        'service-body-agendas.show' => [
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'nothing | other, approved' => self::RSC,
            'nothing | other, released' => self::SIGNED_IN,
            'service body | own, draft' => self::SERVICE_BODY_OR_RSC,
            'service body | own, submitted' => self::SERVICE_BODY_OR_RSC,
            'service body | own, approved' => self::SERVICE_BODY_OR_RSC,
            'service body | own, released' => self::SIGNED_IN,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'service body | other, approved' => self::RSC,
            'service body | other, released' => self::SIGNED_IN,
            'group | own, draft' => self::RSC,
            'group | own, submitted' => self::RSC,
            'group | own, approved' => self::RSC,
            'group | own, released' => self::SIGNED_IN,
        ],
        'api.v1.service-body-agendas.show' => [
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'nothing | other, approved' => self::RSC,
            'nothing | other, released' => self::ANYONE,
            'service body | own, draft' => self::SERVICE_BODY_OR_RSC,
            'service body | own, submitted' => self::SERVICE_BODY_OR_RSC,
            'service body | own, approved' => self::SERVICE_BODY_OR_RSC,
            'service body | own, released' => self::ANYONE,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'service body | other, approved' => self::RSC,
            'service body | other, released' => self::ANYONE,
            'group | own, draft' => self::RSC,
            'group | own, submitted' => self::RSC,
            'group | own, approved' => self::RSC,
            'group | own, released' => self::ANYONE,
        ],
        'service-body-agendas.pdf' => [
            'nothing | other, draft' => self::RSC,
            'nothing | other, released' => self::SIGNED_IN,
            'service body | own, draft' => self::SERVICE_BODY_OR_RSC,
            'service body | own, released' => self::SIGNED_IN,
            'service body | other, draft' => self::RSC,
            'service body | other, released' => self::SIGNED_IN,
        ],
        'service-body-agendas.downloadAttachment' => [
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'nothing | other, approved' => self::RSC,
            'nothing | other, released' => self::SIGNED_IN,
            'service body | own, draft' => self::SERVICE_BODY_OR_RSC,
            'service body | own, submitted' => self::SERVICE_BODY_OR_RSC,
            'service body | own, approved' => self::SERVICE_BODY_OR_RSC,
            'service body | own, released' => self::SIGNED_IN,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'service body | other, approved' => self::RSC,
            'service body | other, released' => self::SIGNED_IN,
        ],
        'service-body-agendas.create' => [
            'nothing' => self::RSC,
            'group' => self::RSC,
            'service body' => self::AGENDA_WRITERS,
        ],
        'service-body-agendas.store' => [
            'nothing | other' => self::RSC,
            'service body | own' => self::AGENDA_WRITERS,
            'service body | own, approve' => self::RSC,
            'group | own' => self::RSC,
        ],
        'api.v1.service-body-agendas.store' => [
            'nothing | other' => self::RSC,
            'service body | own' => self::AGENDA_WRITERS,
            'service body | other' => self::RSC,
            'service body | own, approve' => self::RSC,
            'group | own' => self::RSC,
        ],
        'service-body-agendas.edit' => [
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'service body | own, draft' => self::AGENDA_WRITERS,
            'service body | own, submitted' => self::RSC,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'group | own, draft' => self::RSC,
        ],
        'service-body-agendas.update' => [
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'service body | own, draft' => self::AGENDA_WRITERS,
            'service body | own, submitted' => self::RSC,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'service body | own, approve' => self::RSC,
            'group | own, draft' => self::RSC,
        ],
        'api.v1.service-body-agendas.update' => [
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'service body | own, draft' => self::AGENDA_WRITERS,
            'service body | own, submitted' => self::RSC,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'service body | own, approve' => self::RSC,
            'group | own, draft' => self::RSC,
        ],
        'service-body-agendas.destroy' => [
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'service body | own, draft' => self::AGENDA_WRITERS,
            'service body | own, submitted' => self::RSC,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'group | own, draft' => self::RSC,
        ],
        'service-body-agendas.restore' => [
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'service body | own, draft' => self::AGENDA_WRITERS,
            'service body | own, submitted' => self::AGENDA_WRITERS,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'group | own, draft' => self::RSC,
        ],
        'api.v1.service-body-agendas.destroy' => [
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::RSC,
            'service body | own, draft' => self::AGENDA_WRITERS,
            'service body | own, submitted' => self::RSC,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::RSC,
            'group | own, draft' => self::RSC,
        ],
        'service-body-agendas.deleteAttachment' => [
            'nothing | other, draft' => self::RSC,
            'nothing | other, submitted' => self::NOBODY,
            'service body | own, draft' => self::SIGNED_IN,
            'service body | own, submitted' => self::NOBODY,
            'service body | other, draft' => self::RSC,
            'service body | other, submitted' => self::NOBODY,
            'group | own, draft' => self::GSR_OR_RSC,
        ],
        'service-body-agendas.approve' => [
            'nothing | other, submitted' => self::RSC,
            'service body | own, submitted' => self::RSC,
            'service body | other, submitted' => self::RSC,
        ],
        'service-body-agendas.returnToDraft' => [
            'nothing | other, submitted' => self::RSC,
            'service body | own, submitted' => self::RSC,
            'service body | other, submitted' => self::RSC,
        ],
        'sb-agendas.guide' => ['nothing' => self::SIGNED_IN],
    ];

    private const LINKS = 'service body agendas, their archive, group agendas, guide';

    /** @var array<string, array<string, string>> position => person => links in the side menu, nobody else has any */
    protected const MENU = [
        'nothing' => ['super admin' => self::LINKS, 'rsc' => self::LINKS],
        'group' => ['super admin' => self::LINKS, 'rsc' => self::LINKS],
        'service body' => ['super admin' => self::LINKS, 'ServiceBody' => self::LINKS, 'rsc' => self::LINKS, self::AGENDA_WRITER => self::LINKS],
    ];

    /** @var array<string, list<string>> permission => what it opens for someone with no role */
    protected const OPENS = [
        'create sb agenda' => [
            'service-body-agendas.create | service body', 'service-body-agendas.store | service body | own', 'api.v1.service-body-agendas.store | service body | own',
        ],
        'edit sb agenda' => [
            'service-body-agendas.edit | service body | own, draft', 'service-body-agendas.update | service body | own, draft', 'api.v1.service-body-agendas.update | service body | own, draft',
        ],
        'delete sb agenda' => [
            'service-body-agendas.destroy | service body | own, draft', 'service-body-agendas.restore | service body | own, draft',
            'service-body-agendas.restore | service body | own, submitted', 'api.v1.service-body-agendas.destroy | service body | own, draft',
        ],
        'approve sb agenda' => [],
    ];

    /** Three permissions count here already, for the person's own service body and whatever their role. */
    public function test_what_each_agenda_permission_opens_by_itself(): void
    {
        $opened = [];
        foreach (array_keys(static::OPENS) as $permission) {
            $opened[$permission] = $this->openedBy($permission);
        }

        $this->assertSame(static::OPENS, $opened);
    }

    public function test_no_other_permission_opens_anything_by_itself(): void
    {
        $this->assertSame([], $this->openedBy(...Permission::whereNotIn('name', array_keys(static::OPENS))->pluck('name')->all()));
    }

    public function test_the_menu_links_each_role_sees(): void
    {
        $this->assertSame(static::MENU, $this->menu([
            'service body agendas' => route('service-body-agendas.index'), 'their archive' => route('service-body-agendas.archive'),
            'group agendas' => route('groups-agendas.archive'), 'guide' => route('sb-agendas.guide'),
        ]));
    }
}
