<?php

namespace Tests\Feature;

use App\Livewire\MeetingFilter;
use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Tests\TestCase;

/**
 * Helpline callers read "closed" as "not for me", so the schedule has to say
 * who each meeting type is for.
 */
class MeetingTypeExplainerTest extends TestCase
{
    use RefreshDatabase;

    private const CLOSED = 'للأعضاء ومن يعتقد أن لديه مشكلة مع تعاطي المخدرات.';

    private const OPEN = 'متاح للجميع، بما في ذلك غير المدمنين والمهتمين بالتعرف على اجتماعات التعافي للمدمنين المجهولين.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);
        app()->setLocale('ar');
    }

    public function test_schedule_page_explains_both_types(): void
    {
        $this->get(route('frontend.meetings'))
            ->assertOk()
            ->assertSee(self::CLOSED)
            ->assertSee(self::OPEN)
            ->assertDontSee('مغلق للمدمنين')
            ->assertDontSee('مفتوح للزوار');
    }

    public function test_schedule_page_is_labelled_in_its_own_language(): void
    {
        foreach (['ar' => 'اجتماعات زمالة المدمنين المجهولين', 'en' => 'Narcotics Anonymous meetings in Egypt'] as $locale => $title) {
            app()->setLocale($locale);

            $page = $this->get(route('frontend.meetings'))->assertOk()
                ->assertSee($title)
                ->assertSee('aria-label="'.__('messages.Close').'"', false)
                ->assertDontSee('messages.schedule_');

            // Real dialogs: the browser handles Esc, Tab and returning focus.
            $this->assertSame(2, substr_count($page->getContent(), '<dialog '));
        }
    }

    public function test_headings_step_down_one_level_at_a_time(): void
    {
        $this->createMeeting('closed');

        $levels = function (array $query): array {
            preg_match_all('/<h([1-6]) class="(?:ms-day-title|mcity-title|mcard-name)"/', Livewire::withQueryParams($query)->test(MeetingFilter::class)->html(), $m);

            return $m[1];
        };

        $this->assertSame(['2', '3'], $levels([]));
        $this->assertSame(['2', '3', '4'], $levels(['day' => 'all']));
    }

    public function test_each_card_explains_its_own_type(): void
    {
        $this->createMeeting('closed');

        $this->assertSame([self::CLOSED], $this->cardExplanations(Livewire::test(MeetingFilter::class)->html()));

        Meeting::query()->update(['type' => 'open']);

        $this->assertSame([self::OPEN], $this->cardExplanations(Livewire::test(MeetingFilter::class)->html()));
    }

    /** The guide above the results explains both types, so look only inside the cards. */
    private function cardExplanations(string $html): array
    {
        preg_match_all('/<p id="meeting-type-help-[^>]*>(.*?)<\/p>/s', $html, $matches);

        return array_map(fn ($text) => trim(html_entity_decode($text)), $matches[1]);
    }

    public function test_business_meeting_card_has_no_newcomer_explanation(): void
    {
        $this->createMeeting('closed', 'Group Business Meeting');

        $page = Livewire::test(MeetingFilter::class)
            ->set('businessMeetingsOnly', true)
            ->assertSee('مجموعة الأمل');

        $this->assertSame([], $this->cardExplanations($page->html()));
    }

    private function createMeeting(string $type, string $topicName = 'Steps'): void
    {
        $day = Day::where('en_name', now()->format('l'))->firstOrFail();
        $serviceBody = ServiceBody::create([
            'ar_name' => 'منطقة', 'en_name' => 'Area', 'day_id' => $day->id, 'date' => '2026-06-01',
            'start_time' => '10:00:00', 'end_time' => '12:00:00', 'location' => 'Location',
        ]);
        $city = City::create(['ar_name' => 'القاهرة', 'en_name' => 'Cairo']);
        $neighborhood = Neighborhood::create(['ar_name' => 'حي', 'en_name' => 'District', 'city_id' => $city->id]);
        $group = Group::create([
            'ar_name' => 'مجموعة الأمل', 'en_name' => 'Hope', 'ar_gsr_name' => 'GSR', 'en_gsr_name' => 'GSR',
            'email' => 'g@example.com', 'phone' => '12345', 'location' => 'https://maps.google.com',
            'ar_address' => 'العنوان', 'en_address' => 'Address', 'group_type' => 'فعلي',
            'service_body_id' => $serviceBody->id, 'neighborhood_id' => $neighborhood->id,
            'user_id' => User::factory()->create()->id,
        ]);
        $topic = Topic::firstOrCreate(['en_name' => $topicName], ['ar_name' => 'موضوع']);
        $meeting = Meeting::create([
            'group_id' => $group->id, 'day_id' => $day->id, 'topic_id' => $topic->id, 'start_time' => '18:00:00',
            'end_time' => '19:30:00', 'type' => $type, 'lang' => 'ar', 'status' => 'available',
        ]);
        $meeting->topics()->sync([$topic->id]);
    }
}
