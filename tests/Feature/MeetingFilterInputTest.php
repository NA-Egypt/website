<?php

namespace Tests\Feature;

use App\Livewire\MeetingExportWizard;
use App\Livewire\MeetingFilter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bots send arrays and numbers where the meetings filter and export wizard
 * expect text; these used to crash the pages (500s in the error log).
 */
class MeetingFilterInputTest extends TestCase
{
    use RefreshDatabase;

    public function test_array_values_in_the_filter_url_are_ignored(): void
    {
        Livewire::withQueryParams([
            'search' => ['x'],
            'day' => ['Monday'],
            'city' => ['a' => 'b'],
            'serviceBody' => [1],
            'group' => [[]],
            'neighborhood' => ['n'],
            'type' => ['t'],
            'recurrence' => ['weekly'],
            'virtualOnly' => ['1'],
        ])->test(MeetingFilter::class)
            ->assertOk()
            ->assertSet('search', '')
            ->assertSet('city', '')
            ->assertSet('recurrence', 'weekly')
            ->assertSet('virtualOnly', false);
    }

    public function test_array_values_sent_to_the_filter_later_are_ignored(): void
    {
        Livewire::test(MeetingFilter::class)
            ->set('search', ['x'])
            ->assertOk()
            ->assertSet('search', '');
    }

    public function test_export_wizard_lists_cannot_be_overwritten_by_the_browser(): void
    {
        $this->actingAs(User::factory()->create());

        $component = Livewire::test(MeetingExportWizard::class)->assertOk();

        $this->assertNotContains('serviceBodies', array_keys($component->instance()->all()));
        $this->assertNotContains('cities', array_keys($component->instance()->all()));
    }
}
