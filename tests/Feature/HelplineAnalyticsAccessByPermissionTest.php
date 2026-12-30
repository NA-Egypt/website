<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Support\LiveRoles;

/**
 * The same recorded access with both areas switched to permissions. Only the
 * planned change differs: "manage helpline" also opens the list in the app.
 */
class HelplineAnalyticsAccessByPermissionTest extends HelplineAnalyticsAccessTest
{
    protected const CAN = ['api.v1.helpline-calls.index' => self::HELPLINE] + parent::CAN;

    protected const PERMISSION_OPENS = [
        'manage helpline' => 'every helpline page and the list in the app',
        'Phoneline' => [],
        'super admin' => [],
        'view api analytics' => ['admin.api_usage.index', 'admin.api_usage.export'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['access.by_permission' => ['helpline', 'analytics']]);
    }

    /** The oddity is gone: an address by itself opens nothing. */
    public function test_known_oddity_the_two_addresses_open_the_helpline_by_themselves(): void
    {
        $person = User::findOrFail($this->people[self::PR]);
        $person->update(['email' => 'someone.else@example.test']);
        $this->assertSame('yes', $this->attempt($person, 'helpline.index'));

        $other = User::findOrFail($this->people[LiveRoles::NO_ROLE]);
        $other->update(['email' => self::PR]);
        $this->assertSame('no', $this->attempt($other, 'helpline.index'));
    }
}
