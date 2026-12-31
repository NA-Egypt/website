<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NextBusinessMeetingDateTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string, list<string>, ?string}> */
    public static function dates(): array
    {
        return [
            'the day before the short month matters' => ['2027-01-28 10:00', 'Tuesday', ['2nd'], '2027-02-09 19:00'],
            '29 January' => ['2027-01-29 10:00', 'Tuesday', ['2nd'], '2027-02-09 19:00'],
            '31 January' => ['2027-01-31 10:00', 'Thursday', ['3rd'], '2027-02-18 19:00'],
            '31 March' => ['2027-03-31 10:00', 'Friday', ['4th'], '2027-04-23 19:00'],
            '31 October' => ['2027-10-31 10:00', 'Monday', ['last'], '2027-11-29 19:00'],
            'into the next year' => ['2026-12-31 10:00', 'Friday', ['2nd'], '2027-01-08 19:00'],
            'later this month' => ['2027-01-05 10:00', 'Tuesday', ['2nd'], '2027-01-12 19:00'],
            'later the same day' => ['2027-01-12 10:00', 'Tuesday', ['2nd'], '2027-01-12 19:00'],
            'already over today' => ['2027-01-12 20:00', 'Tuesday', ['2nd'], '2027-02-09 19:00'],
            'weekly, another day' => ['2026-12-31 10:00', 'Saturday', ['weekly'], '2027-01-02 19:00'],
            'weekly, later today' => ['2027-01-02 10:00', 'Saturday', ['weekly'], '2027-01-02 19:00'],
            'weekly, already over today' => ['2027-01-02 20:00', 'Saturday', ['weekly'], '2027-01-09 19:00'],
            'no recurrence means weekly' => ['2026-12-31 10:00', 'Saturday', [], '2027-01-02 19:00'],
        ];
    }

    /** @param list<string> $recurrence */
    #[DataProvider('dates')]
    public function test_the_next_date(string $now, string $day, array $recurrence, string $expected): void
    {
        $this->travelTo($now);
        $meeting = new Meeting(['start_time' => '19:00:00', 'recurrence' => $recurrence]);
        $meeting->setRelation('day', new Day(['en_name' => $day]));

        $this->assertSame($expected, $meeting->getNextOccurrence()?->format('Y-m-d H:i'));
    }

    public function test_the_agenda_form_suggests_it(): void
    {
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        $this->travelTo('2027-01-31 10:00');
        $gsr = User::factory()->create()->assignRole(Role::findOrCreate('gsr', 'web'));
        $day = Day::create(['ar_name' => 'الثلاثاء', 'en_name' => 'Tuesday']);
        $body = ServiceBody::create(['ar_name' => 'x', 'en_name' => 'x', 'day_id' => $day->id, 'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'x']);
        $area = Neighborhood::create(['ar_name' => 'x', 'en_name' => 'x', 'city_id' => City::create(['ar_name' => 'x', 'en_name' => 'x'])->id]);
        $group = Group::create([
            'ar_name' => 'x', 'en_name' => 'x', 'ar_gsr_name' => 'x', 'en_gsr_name' => 'x', 'phone' => '1', 'user_id' => $gsr->id,
            'service_body_id' => $body->id, 'neighborhood_id' => $area->id, 'ar_address' => 'x', 'en_address' => 'x',
        ]);
        $topic = Topic::create(['ar_name' => 'x', 'en_name' => 'Group Business Meeting']);
        Meeting::create([
            'group_id' => $group->id, 'day_id' => $day->id, 'topic_id' => $topic->id, 'start_time' => '19:00', 'end_time' => '20:00',
            'type' => 'open', 'lang' => 'arabic', 'status' => 'available', 'recurrence' => ['2nd'],
        ])->topics()->sync([$topic->id]);

        $this->actingAs($gsr)->get(route('agenda.create', ['group_id' => $group->id]))->assertOk()->assertSee('value="2027-02-09T19:00"', false);
    }
}
