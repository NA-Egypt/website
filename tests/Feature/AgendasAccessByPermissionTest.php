<?php

namespace Tests\Feature;

use Spatie\Permission\Models\Permission;

/**
 * The same recorded access with groups, meetings and agendas switched to
 * permissions: every role must be able to do exactly what it can do today.
 */
class AgendasAccessByPermissionTest extends AgendasAccessTest
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['access.by_permission' => ['groups']]);
    }

    /** The three for service body agendas open nothing alone: whose agendas it is now goes by permission too. */
    public function test_what_each_agenda_permission_opens_by_itself(): void
    {
        parent::test_what_each_agenda_permission_opens_by_itself();
        $this->assertOpensWhatTheRoleCan('rsc', [], 'manage all group agendas', 'manage all service body agendas', 'create sb agenda', 'edit sb agenda', 'delete sb agenda');
        // The app takes a GSR's service body from their group, and does so by role.
        $this->assertOpensWhatTheRoleCan('gsr', ['service-body-agendas.deleteAttachment | group | own, draft'], 'manage own group');
        $this->assertOpensWhatTheRoleCan('ServiceBody', [], 'view own service body groups');
        $this->assertOpensWhatTheRoleCan(self::AGENDA_WRITER, [], 'view own service body groups', 'create sb agenda', 'edit sb agenda', 'delete sb agenda');
    }

    public function test_no_other_permission_opens_anything_by_itself(): void
    {
        $this->assertSame([], $this->openedBy(...Permission::whereNotIn('name', [
            ...array_keys(self::OPENS), 'manage all group agendas', 'manage all service body agendas', 'manage own group', 'view own service body groups',
        ])->pluck('name')->all()));
    }
}
