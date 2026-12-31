<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/** The permissions of each role on the live site on 31 December 2026. */
final class LiveRoles
{
    public const NO_ROLE = 'no role';

    public const ROLES = [
        'super admin' => ['acknowledge inventory slips', 'approve literature requests', 'approve sb agenda', 'create calendar events', 'create sb agenda', 'delete sb agenda', 'edit literature requests', 'edit sb agenda', 'manage calendar events', 'manage literature requests', 'manage store', 'manage whatsapp', 'reply whatsapp messages', 'view api analytics', 'view inventory slips', 'view lit inventory', 'view lit ledger', 'view whatsapp chats'],
        'gsr' => ['gsr'],
        'Committees' => ['can_manage_calendar', 'Committees', 'create calendar events', 'manage own forms'],
        'ServiceBody' => ['create calendar events', 'edit literature requests', 'FAC', 'manage literature requests', 'manage own forms', 'RCM', 'Sec'],
        'Phoneline' => ['Phoneline', 'reply whatsapp messages', 'view whatsapp chats'],
        'rsc' => ['approve sb agenda', 'can_manage_calendar', 'create calendar events', 'create sb agenda', 'delete sb agenda', 'edit sb agenda', 'manage calendar events', 'manage own forms', 'rsc', 'view inventory slips', 'view lit ledger'],
        'Form Builder' => ['manage own forms'],
        'Store Manager' => ['edit literature requests', 'manage literature requests', 'manage store', 'view inventory slips', 'view lit ledger'],
        'Lit User' => ['acknowledge inventory slips', 'create calendar events', 'edit literature requests', 'manage literature requests', 'view inventory slips', 'view lit inventory', 'view lit ledger'],
        'Treasurer' => ['approve literature requests', 'edit literature requests', 'manage literature requests'],
        'Workgroups' => [],
        self::NO_ROLE => [],
    ];

    /** Adds the permissions that replace role names, granted as on the live site. Call it once the roles exist. */
    public static function addNewPermissions(): void
    {
        foreach (['110000_add_literature_permissions', '120000_add_helpline_permission', '130000_add_report_permissions', '140000_add_group_permissions'] as $migration) {
            (require database_path("migrations/2026_12_31_{$migration}.php"))->up();
        }
    }

    /**
     * What the silent comparison wrote down, but for the one known difference:
     * people with no role read reports before release day. The side menu asks.
     *
     * @return list<array<mixed>>
     */
    public static function differences(): array
    {
        $all = array_map(fn ($record) => $record->context, Log::channel('access')->getLogger()->getHandlers()[0]->getRecords());

        return array_values(array_filter($all, fn (array $difference) => $difference['rule'] !== 'read reports before release day'
            || $difference['permission_says'] !== 'no'
            || User::findOrFail($difference['user_id'])->roles->isNotEmpty()));
    }
}
