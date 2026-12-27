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

    public function test_each_card_explains_its_own_type(): void
    {
        $this->createMeeting('closed');

        Livewire::test(MeetingFilter::class)
            ->assertSee(self::CLOSED)
            ->assertDontSee(self::OPEN);

        Meeting::query()->update(['type' => 'open']);

        Livewire::test(MeetingFilter::class)
            ->assertSee(self::OPEN)
            ->assertDontSee(self::CLOSED);
    }

    public function test_business_meeting_card_has_no_newcomer_explanation(): void
    {
        $this->createMeeting('closed', 'Group Business Meeting');

        Livewire::test(MeetingFilter::class)
            ->set('businessMeetingsOnly', true)
            ->assertSee('مجموعة الأمل')
            ->assertDontSee(self::CLOSED);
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
