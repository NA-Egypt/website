<?php

namespace Tests\Feature;

use Spatie\Permission\Models\Permission;

/**
 * The same recorded access with groups, meetings and agendas switched to
 * permissions: every role must be able to do exactly what it can do today.
 */
class GroupsMeetingsAccessByPermissionTest extends GroupsMeetingsAccessTest
{
    private const NEW = ['view all groups and meetings', 'manage online groups', 'manage own group', 'view own service body groups'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['access.by_permission' => ['groups']]);
    }

    /** Instead of "no permission opens anything": now the new ones do, and nothing more than their role. */
    public function test_no_permission_opens_anything_by_itself(): void
    {
        $this->assertOpensWhatTheRoleCan('rsc', [], 'view all groups and meetings', 'manage online groups');
        $this->assertOpensWhatTheRoleCan('gsr', [], 'manage own group');
        $this->assertOpensWhatTheRoleCan('ServiceBody', [], 'view own service body groups');
        $this->assertSame([], $this->openedBy(...Permission::whereNotIn('name', self::NEW)->pluck('name')->all()));
    }

    public function test_the_two_lists_for_rsc_are_apart(): void
    {
        $lists = $this->openedBy('view all groups and meetings');
        $online = $this->openedBy('manage online groups');

        $this->assertSame([], array_filter($lists, fn (string $case) => str_contains($case, 'direct-online-group')));
        $this->assertSame($online, array_filter($online, fn (string $case) => str_contains($case, 'direct-online-group')));
        $this->assertNotEmpty($online);
    }
}
