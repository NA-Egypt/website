<?php

namespace Tests\Feature;

use App\Livewire\MeetingFilter;
use App\Models\City;
use App\Models\Day;
use App\Models\DirectOnlineGroup;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\Topic;
use App\Models\User;
use App\Support\MeetingSearch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MeetingSearchTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Group> */
    private array $groups = [];

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('ar');
        $this->travelTo('2026-12-27 12:00:00'); // a Sunday

        $topic = Topic::forceCreate(['en_name' => 'Discussion', 'ar_name' => 'مناقشة']);
        $body = ServiceBody::forceCreate(['en_name' => 'Upper Egypt', 'ar_name' => 'الصعيد', 'day_id' => 1, 'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'x']);
        $user = User::factory()->create();

        foreach ([['Qena', 'قنا', 'Friday'], ['Al-Minya', 'المنيا', 'Friday'], ['Fayoum', 'الفيوم', 'Friday'], ['Alexandria', 'الإسكندرية', 'Sunday']] as $i => [$en, $ar, $day]) {
            $city = City::forceCreate(['en_name' => $en, 'ar_name' => $ar]);
            $area = Neighborhood::forceCreate(['en_name' => "Area $i", 'ar_name' => "حي $i", 'city_id' => $city->id]);
            $this->groups[$ar] = Group::forceCreate([
                'en_name' => "Group $i", 'ar_name' => $i === 3 ? 'طريقنا' : "مجموعة $i", 'group_type' => 'فعلي', 'ar_gsr_name' => 'سري', 'en_gsr_name' => 'Secret',
                'phone' => '01000000000', 'location' => '', 'service_body_id' => $body->id, 'neighborhood_id' => $area->id, 'user_id' => $user->id,
                'ar_address' => $i === 3 ? 'شارع القناة' : 'شارع', 'en_address' => 'Street',
            ]);
            $this->meet($day, $topic, ['group_id' => $this->groups[$ar]->id]);
        }

        $online = DirectOnlineGroup::forceCreate(['en_name' => 'Wisdom', 'ar_name' => 'الحكمة أونلاين', 'location' => 'https://zoom.us/j/1']);
        $this->meet('Friday', $topic, ['direct_online_group_id' => $online->id]);

        // As on the live site, where the column was added but never filled in.
        foreach (['cities', 'neighborhoods', 'groups', 'direct_online_groups'] as $table) {
            DB::table($table)->update(['search_text' => null]);
        }
    }

    private function meet(string $day, Topic $topic, array $owner): void
    {
        Meeting::forceCreate($owner + [
            'day_id' => Day::where('en_name', $day)->value('id'), 'topic_id' => $topic->id, 'start_time' => '19:00', 'end_time' => '20:00',
            'type' => 'open', 'lang' => 'arabic', 'status' => 'available',
        ]);
    }

    public static function places(): array
    {
        return [
            ['قنا', 'قنا'], ['قناة', 'الإسكندرية'], ['المنيا', 'المنيا'], ['الفيوم', 'الفيوم'], ['منيا', 'المنيا'], ['المنيه', null], ['الف', 'الفيوم'],
            ['اسكندريه', 'الإسكندرية'], ['QENA', 'قنا'], ['minya', 'المنيا'], ['الفيوم مجموعة', 'الفيوم'], ['سري', null], ['01000000000', null], ['!!', null],
        ];
    }

    #[DataProvider('places')]
    public function test_a_place_is_found_however_it_is_typed(string $typed, ?string $city): void
    {
        $found = Livewire::test(MeetingFilter::class)->set('search', $typed)->viewData('meetings');

        $this->assertSame($city ? [$this->groups[$city]->id] : [], $found->pluck('group_id')->all());
    }

    public function test_an_empty_day_opens_the_whole_week_and_comes_back(): void
    {
        $page = Livewire::test(MeetingFilter::class)->assertSet('day', 'الأحد')
            ->set('search', 'قنا')->assertSet('day', 'all')->assertSee(__('messages.schedule_week_today'));

        $page->set('search', '')->assertSet('day', 'الأحد')->assertDontSee(__('messages.schedule_week_today'));

        // Asking for a day afterwards is respected, even when it is empty.
        $page->set('search', 'قنا')->set('day', 'الاثنين')->assertSet('day', 'الاثنين')
            ->assertViewHas('allDaysCount', 1);

        $page->call('clearFilters')->set('city', 'قنا')->assertSet('day', 'all');
        $page->set('city', 'الإسكندرية')->assertSet('day', 'الأحد');
    }

    public function test_an_empty_search_points_to_the_other_format(): void
    {
        Livewire::test(MeetingFilter::class)->set('search', 'الحكمة')
            ->assertSee(__('messages.schedule_show_online').' (1)')
            ->call('setFormat', 'online')->assertViewHas('meetings', fn ($m) => $m->count() === 1)
            ->set('search', 'قنا')->assertSee(__('messages.schedule_show_in_person').' (1)');
    }

    public function test_the_download_matches_the_page(): void
    {
        Model::preventLazyLoading(false); // as on the live site

        $csv = $this->withoutMiddleware()->withHeader('User-Agent', 'Mozilla/5.0 Chrome/120 Safari/537.36')
            ->get(route('exportMeetingsToCSV', ['search' => 'قنا', 'day' => 'all']))->assertOk()->streamedContent();

        $this->assertStringContainsString('قنا', $csv);
        $this->assertStringNotContainsString('الفيوم', $csv);
    }

    public function test_long_lists_open_the_search_window_and_carry_both_languages(): void
    {
        $page = Livewire::test(MeetingFilter::class);

        foreach (['city', 'neighborhood', 'group', 'serviceBody'] as $field) {
            $page->assertSeeHtml('data-pick="'.$field.'"')->assertSeeHtml('wire:model.live="'.$field.'"');
        }

        $page->assertSeeHtml('data-find="'.MeetingSearch::key('المنيا', 'Al-Minya').'"');
        $this->withoutMiddleware()->get(route('frontend.meetings'))->assertOk()->assertSee('id="pickList"', false);
    }
}
