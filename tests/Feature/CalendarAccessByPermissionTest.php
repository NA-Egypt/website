<?php

namespace Tests\Feature;

/**
 * The same recorded access with the calendar switched to permissions: every
 * role must be able to do exactly what it can do today.
 */
class CalendarAccessByPermissionTest extends CalendarAccessTest
{
    /** The old "can_manage_calendar" stops counting. */
    protected const PERMISSION_OPENS = ['can_manage_calendar' => []] + parent::PERMISSION_OPENS;

    protected function setUp(): void
    {
        parent::setUp();

        config(['access.by_permission' => ['calendar']]);
    }

    /** Now the yearly page agrees with the rest of the site. */
    public function test_managing_events_by_permission_does_not_count_in_the_yearly_pages_own_actions(): void
    {
        $user = $this->writerWhoManagesWithoutTheRscRole();

        $this->assertSame('yes', $this->attempt($user, 'web-calendar-events.update | other'));
        $this->assertSame('yes', $this->attempt($user, 'page.saveEvent | other'));
    }
}
