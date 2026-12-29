<?php

namespace App\Support;

/**
 * The part of the dashboard a page or task belongs to. Each area has its own
 * colour (resources/css/dashboard-colours.css), the same in the menu, on the
 * home page and on the page itself.
 */
class DashboardArea
{
    private const ROUTES = [
        'workspace' => ['dashboard', 'calendar', 'web-calendar-events', 'notifications'],
        'meetings' => [
            'meeting', 'meetings', 'group', 'direct-online-group', 'gsr', 'searches', 'exportMeetingsToCSV', 'exportMeetingsToPDF',
            'serviceBody', 'serviceCommittee', 'workgroup', 'city', 'neighborhood', 'topic',
        ],
        'reports' => ['committee-reports', 'reports', 'service-body-agendas', 'sb-agendas', 'agenda', 'groups-agendas', 'decisions', 'decarch'],
        'literature' => ['store', 'lit', 'slips', 'literature-requests', 'committee-literature', 'inventory'],
        'services' => ['helpline', 'whatsapp', 'forms', 'change-requests', 'facebook-targeting'],
        'admin' => ['users', 'permissions', 'roles', 'subscribers', 'transactions', 'admin', 'apk'],
    ];

    private const TASKS = [
        'whatsapp_waiting' => 'services',
        'change_requests' => 'services',
        'delivery_confirm' => 'literature',
        'literature_send' => 'literature',
        'cart_submit' => 'literature',
        'slips_receive' => 'literature',
        'literature_fulfil' => 'literature',
        'committee_literature_fulfil' => 'literature',
    ];

    public static function ofRoute(?string $name): string
    {
        $section = explode('.', (string) $name)[0];

        foreach (self::ROUTES as $area => $sections) {
            if (in_array($section, $sections, true)) {
                return $area;
            }
        }

        return 'workspace';
    }

    /** Every other task is about a report or an agenda. */
    public static function ofTask(string $key): string
    {
        return self::TASKS[$key] ?? 'reports';
    }
}
