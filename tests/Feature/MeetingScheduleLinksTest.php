<?php

namespace Tests\Feature;

use App\Http\Controllers\MeetingFilterController;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * What a visitor sees when they open, refresh or share a link to the schedule.
 */
class MeetingScheduleLinksTest extends TestCase
{
    use RefreshDatabase;

    private Day $today;

    private Day $otherDay;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('en');

        $this->today = Day::where('en_name', now()->format('l'))->firstOrFail();
        $this->otherDay = Day::where('id', '!=', $this->today->id)->firstOrFail();

        $city = City::forceCreate(['id' => 1, 'en_name' => 'Cairo', 'ar_name' => 'القاهرة']);
        $area = Neighborhood::forceCreate(['id' => 1, 'en_name' => 'Nasr City', 'ar_name' => 'مدينة نصر', 'city_id' => $city->id]);
        $serviceBody = ServiceBody::forceCreate([
            'id' => 1, 'en_name' => 'Cairo Area', 'ar_name' => 'منطقة القاهرة', 'day_id' => 1,
            'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'Cairo',
        ]);
        Group::forceCreate([
            'id' => 1, 'en_name' => 'Hope', 'ar_name' => 'الأمل', 'group_type' => 'فعلي',
            'ar_gsr_name' => 'x', 'en_gsr_name' => 'x', 'phone' => '1', 'location' => 'https://maps.google.com',
            'service_body_id' => $serviceBody->id, 'neighborhood_id' => $area->id,
            'user_id' => User::factory()->create()->id, 'ar_address' => 'عنوان', 'en_address' => 'Address',
        ]);
        $online = DirectOnlineGroup::forceCreate(['id' => 1, 'en_name' => 'Zoom Hope', 'ar_name' => 'أمل زووم', 'location' => 'https://zoom.us/j/1']);

        $this->meeting(1, $this->today, '21:00', ['group_id' => 1]);
        $this->meeting(2, $this->today, '18:00', ['group_id' => 1]);
        $this->meeting(3, $this->otherDay, '19:00', ['group_id' => 1]);
        $this->meeting(4, $this->today, '20:00', ['direct_online_group_id' => $online->id]);
    }

    private function meeting(int $id, Day $day, string $start, array $owner): void
    {
        Meeting::forceCreate($owner + [
            'id' => $id, 'day_id' => $day->id, 'topic_id' => Topic::firstOrCreate(['en_name' => 'Discussion', 'ar_name' => 'مناقشة'])->id, 'start_time' => $start, 'end_time' => '22:00',
            'type' => 'closed', 'lang' => 'arabic', 'status' => 'available',
        ]);
    }

    private function open(array $query = [])
    {
        return Livewire::withQueryParams($query)->test(MeetingFilter::class);
    }

    private function ids($component): array
    {
        return $component->viewData('meetings')->pluck('id')->all();
    }

    public function test_online_links_show_todays_online_meetings(): void
    {
        $page = $this->open(['type' => 'online'])
            ->assertSet('virtualOnly', true)
            ->assertSet('type', '')
            ->assertSet('day', $this->today->en_name);

        $this->assertSame([4], $this->ids($page));
    }

    public function test_online_links_are_sent_to_an_address_that_survives_a_refresh(): void
    {
        $request = Request::create('/ar/meetings?type=online&city=Cairo');
        $response = app(MeetingFilterController::class)->filterMeetings($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        parse_str((string) parse_url($response->getTargetUrl(), PHP_URL_QUERY), $query);
        $this->assertSame(['city' => 'Cairo', 'virtualOnly' => 'true'], $query);
    }

    public function test_a_plain_visit_starts_on_today_in_time_order(): void
    {
        $page = $this->open()->assertSet('day', $this->today->en_name);

        $this->assertSame([2, 1], $this->ids($page));
    }

    public function test_all_days_survives_a_refresh_and_starts_on_today(): void
    {
        $page = $this->open(['day' => 'all'])->assertSet('day', 'all');

        $this->assertSame([2, 1, 3], $this->ids($page));
    }

    public function test_a_place_link_shows_the_whole_week_unless_it_names_a_day(): void
    {
        $this->assertEqualsCanonicalizing([1, 2, 3], $this->ids($this->open(['city' => 'Cairo'])->assertSet('day', 'all')));

        $page = $this->open(['city' => 'Cairo', 'day' => $this->today->en_name]);
        $this->assertSame([2, 1], $this->ids($page));
    }

    public function test_choosing_today_in_a_city_keeps_the_day_in_the_address(): void
    {
        $page = $this->open()->set('city', 'Cairo')->assertSet('day', $this->today->en_name);

        $this->assertStringContainsString("searchParams.set('day'", json_encode($page->effects['xjs'] ?? [], JSON_UNESCAPED_SLASHES));
    }

    public function test_the_search_box_stays_when_nothing_matches(): void
    {
        $page = $this->open()->set('search', 'zzzz')->assertSeeHtml('id="search-input-box"');

        $this->assertSame([], $this->ids($page));
    }

    public function test_the_csv_link_carries_every_filter(): void
    {
        $this->open(['type' => 'online'])->assertSeeHtml('virtualOnly=1');
        $this->open(['englishOnly' => 'true', 'day' => 'all'])->assertDontSeeHtml('virtualOnly=1');

        Meeting::whereKey(1)->update(['lang' => 'english']);
        $this->open(['englishOnly' => 'true'])->assertSeeHtml('englishOnly=1');
    }

    public function test_the_csv_names_online_groups(): void
    {
        request()->merge(['virtualOnly' => 1]);
        request()->headers->set('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140.0');

        ob_start();
        app(MeetingFilterController::class)->exportMeetingsToCSV()->sendContent();

        $this->assertStringContainsString('Zoom Hope', (string) ob_get_clean());
    }

    public function test_the_mobile_api_keeps_its_own_order(): void
    {
        $ids = $this->getJson('/api/v1/meetings?day='.$this->today->en_name)->assertOk()->json('data.*.id');

        $this->assertSame([1, 2], $ids);
    }

    public function test_filters_add_up_instead_of_clearing_each_other(): void
    {
        $page = $this->open()
            ->set('type', 'closed')
            ->set('city', 'Cairo')
            ->set('neighborhood', 'Nasr City')
            ->set('group', 'Hope')
            ->set('serviceBody', 'Cairo Area')
            ->assertSet('day', $this->today->en_name)
            ->assertSet('type', 'closed')
            ->assertSet('city', 'Cairo')
            ->assertSet('neighborhood', 'Nasr City')
            ->assertSet('group', 'Hope');

        $this->assertSame([2, 1], $this->ids($page));
    }

    public function test_a_new_city_drops_only_the_area_and_group_outside_it(): void
    {
        City::forceCreate(['id' => 2, 'en_name' => 'Giza', 'ar_name' => 'الجيزة']);

        $page = $this->open()->set('type', 'closed')->set('neighborhood', 'Nasr City')->set('group', 'Hope');

        $page->set('city', 'Cairo')->assertSet('neighborhood', 'Nasr City')->assertSet('group', 'Hope');
        $page->set('city', 'Giza')->assertSet('neighborhood', '')->assertSet('group', '')->assertSet('type', 'closed');
    }

    public function test_choosing_online_drops_the_place_and_keeps_the_day(): void
    {
        $page = $this->open()->set('city', 'Cairo')->call('setFormat', 'online')
            ->assertSet('city', '')
            ->assertSet('day', $this->today->en_name);

        $this->assertSame([4], $this->ids($page));
        $this->assertSame([2, 1], $this->ids($page->call('setFormat', 'in-person')));
    }

    public function test_an_empty_result_only_offers_choices_that_have_meetings(): void
    {
        Meeting::whereIn('id', [1, 2])->delete();

        // Choosing the group opens its week; going back to today is then the visitor's own choice.
        $this->open()->set('group', 'Hope')->assertSet('day', 'all')
            ->set('day', $this->today->en_name)
            ->assertSee(__('messages.schedule_show_all_days').' (1)')
            ->assertDontSee(__('messages.schedule_show_online').' (');

        $this->open()
            ->assertSee(__('messages.schedule_show_online').' (1)')
            ->call('setFormat', 'online')
            ->assertDontSeeHtml('class="ms-empty"');

        $this->open()->set('search', 'zzzz')
            ->assertDontSee(__('messages.schedule_show_all_days').' (')
            ->assertSee(__('messages.schedule_clear_all'));
    }

    public function test_the_day_row_starts_on_today(): void
    {
        $days = $this->open()->viewData('days');

        $this->assertCount(7, $days);
        $this->assertSame($this->today->id, $days->first()->id);
    }

    public function test_result_counts_read_naturally_in_arabic(): void
    {
        $count = fn (int $n) => trans_choice('messages.schedule_count', $n, [], 'ar');

        $this->assertSame(
            ['لا توجد اجتماعات', 'اجتماع واحد', 'اجتماعان', '3 اجتماعات', '30 اجتماعًا'],
            array_map($count, [0, 1, 2, 3, 30])
        );
    }
}
