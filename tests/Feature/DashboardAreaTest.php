<?php

namespace Tests\Feature;

use App\Support\DashboardArea;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardAreaTest extends TestCase
{
    /** @return array<string, array{?string, string}> */
    public static function pages(): array
    {
        return [
            'home' => ['dashboard', 'workspace'],
            'calendar' => ['calendar.index', 'workspace'],
            'groups' => ['group.index', 'meetings'],
            'structure' => ['serviceBody.index', 'meetings'],
            'reports' => ['committee-reports.show', 'reports'],
            'agendas' => ['service-body-agendas.index', 'reports'],
            'store' => ['store.stocktaking.index', 'literature'],
            'whatsapp' => ['whatsapp.inbox', 'services'],
            'users' => ['users.index', 'admin'],
            'unknown' => ['something.new', 'workspace'],
            'no name' => [null, 'workspace'],
        ];
    }

    #[DataProvider('pages')]
    public function test_a_page_gets_the_colour_of_its_area(?string $route, string $area): void
    {
        $this->assertSame($area, DashboardArea::ofRoute($route));
    }

    public function test_tasks_get_the_colour_of_the_page_they_open(): void
    {
        $this->assertSame('reports', DashboardArea::ofTask('sb_agendas_approve'));
        $this->assertSame('literature', DashboardArea::ofTask('cart_submit'));
        $this->assertSame('services', DashboardArea::ofTask('whatsapp_waiting'));
    }

    public function test_every_area_has_its_colours(): void
    {
        $css = file_get_contents(resource_path('css/dashboard-colours.css'));

        foreach (['workspace', 'meetings', 'reports', 'literature', 'services', 'admin'] as $area) {
            $this->assertStringContainsString("--area-{$area}-soft:", $css);
            $this->assertStringContainsString("[data-area=\"{$area}\"]", $css);
        }
    }
}
