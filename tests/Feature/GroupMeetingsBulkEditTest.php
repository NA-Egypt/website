<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Neighborhood;
use App\Models\Option;
use App\Models\ServiceBody;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GroupMeetingsBulkEditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Group $group;

    private Group $otherGroup;

    private Day $day;

    private Topic $speaker;

    private Topic $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);

        Role::firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('super admin');

        $this->day = Day::firstOrCreate(['id' => 1], ['name' => 'Saturday']);
        $serviceBody = ServiceBody::firstOrCreate(['id' => 1], [
            'en_name' => 'Cairo', 'ar_name' => 'القاهرة', 'day_id' => $this->day->id,
            'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'Cairo',
        ]);
        $city = City::firstOrCreate(['id' => 1], ['en_name' => 'Cairo', 'ar_name' => 'القاهرة']);
        $neighborhood = Neighborhood::firstOrCreate(['id' => 1], [
            'en_name' => 'Heliopolis', 'ar_name' => 'مصر الجديدة', 'city_id' => $city->id,
        ]);

        $makeGroup = fn (int $id) => Group::forceCreate([
            'id' => $id, 'en_name' => "Group $id", 'ar_name' => "مجموعة $id", 'group_type' => 'فعلي',
            'ar_gsr_name' => 'Test', 'en_gsr_name' => 'Test', 'phone' => '1234567890', 'location' => 'Cairo',
            'service_body_id' => $serviceBody->id, 'neighborhood_id' => $neighborhood->id,
            'user_id' => $this->admin->id, 'ar_address' => 'العنوان', 'en_address' => 'Address',
        ]);
        $this->group = $makeGroup(1);
        $this->otherGroup = $makeGroup(2);

        $this->speaker = Topic::forceCreate(['id' => 6, 'en_name' => 'Speaker', 'ar_name' => 'متحدث']);
        $this->business = Topic::forceCreate(['id' => 27, 'en_name' => 'Group Business Meeting', 'ar_name' => 'اجتماع عمل المجموعة']);
    }

    private function meeting(Group $group, array $attrs = []): Meeting
    {
        return Meeting::forceCreate($attrs + [
            'group_id' => $group->id, 'day_id' => $this->day->id, 'topic_id' => $this->speaker->id,
            'start_time' => '18:00', 'end_time' => '19:00', 'type' => 'open', 'lang' => 'arabic',
            'status' => 'available', 'recurrence' => ['weekly'],
        ]);
    }

    private function row(array $overrides = []): array
    {
        return $overrides + [
            'day_id' => $this->day->id, 'start_time' => '18:00', 'end_time' => '19:00',
            'type' => 'open', 'lang' => 'arabic', 'status' => 'available',
            'recurrence' => ['weekly'], 'topics' => [$this->speaker->id],
        ];
    }

    public function test_super_admin_sees_bulk_edit_page_with_all_group_meetings(): void
    {
        $m1 = $this->meeting($this->group);
        $m2 = $this->meeting($this->group, ['start_time' => '20:00', 'end_time' => '21:00']);

        $this->actingAs($this->admin)
            ->get(route('group.meetings.edit', $this->group))
            ->assertOk()
            ->assertSee("meetings[{$m1->id}][id]", false)
            ->assertSee("meetings[{$m2->id}][id]", false);
    }

    public function test_non_super_admin_cannot_access_bulk_edit(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('group.meetings.edit', $this->group))->assertForbidden();
        $this->actingAs($user)->put(route('group.meetings.update', $this->group), ['meetings' => []])->assertForbidden();
    }

    public function test_updates_creates_and_deletes_in_one_submit(): void
    {
        $option = Option::first() ?? Option::forceCreate(['en_name' => 'Wheelchair', 'ar_name' => 'كرسي متحرك']);
        $keep = $this->meeting($this->group);
        $remove = $this->meeting($this->group, ['start_time' => '20:00', 'end_time' => '21:00']);

        $this->actingAs($this->admin)
            ->put(route('group.meetings.update', $this->group), ['meetings' => [
                $keep->id => $this->row(['id' => $keep->id, 'start_time' => '17:00', 'end_time' => '18:30', 'status' => 'suspended', 'options' => [$option->id]]),
                $remove->id => ['id' => $remove->id, '_delete' => '1'],
                'new_1' => $this->row(['start_time' => '10:00', 'end_time' => '11:00', 'recurrence' => ['1st', '3rd']]),
            ]])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('searches.meeting', $this->group->id));

        $keep->refresh();
        $this->assertSame('17:00', substr($keep->start_time, 0, 5));
        $this->assertSame('suspended', $keep->status);
        $this->assertSame([$option->id], $keep->options->pluck('id')->all());

        $this->assertSoftDeleted($remove);

        $new = Meeting::where('group_id', $this->group->id)->where('start_time', 'like', '10:00%')->first();
        $this->assertNotNull($new);
        $this->assertSame(['1st', '3rd'], $new->recurrence);
        $this->assertSame([$this->speaker->id], $new->topics->pluck('id')->all());
    }

    public function test_meeting_from_another_group_is_rejected(): void
    {
        $foreign = $this->meeting($this->otherGroup);

        $this->actingAs($this->admin)
            ->put(route('group.meetings.update', $this->group), ['meetings' => [
                0 => $this->row(['id' => $foreign->id, 'start_time' => '07:00', 'end_time' => '08:00']),
            ]])
            ->assertSessionHasErrors('meetings.0.id');

        $this->assertSame('18:00', substr($foreign->fresh()->start_time, 0, 5));
    }

    public function test_business_rule_error_on_one_row_saves_nothing(): void
    {
        $a = $this->meeting($this->group);
        $b = $this->meeting($this->group, ['start_time' => '20:00', 'end_time' => '21:00']);

        $this->actingAs($this->admin)
            ->put(route('group.meetings.update', $this->group), ['meetings' => [
                $a->id => $this->row(['id' => $a->id, 'start_time' => '12:00', 'end_time' => '13:00']),
                $b->id => $this->row(['id' => $b->id, 'topics' => [$this->business->id, $this->speaker->id]]),
            ]])
            ->assertSessionHasErrors("meetings.{$b->id}.topics");

        $this->assertSame('18:00', substr($a->fresh()->start_time, 0, 5));
    }

    public function test_weekly_with_specific_weeks_is_rejected(): void
    {
        $a = $this->meeting($this->group);

        $this->actingAs($this->admin)
            ->put(route('group.meetings.update', $this->group), ['meetings' => [
                $a->id => $this->row(['id' => $a->id, 'recurrence' => ['weekly', '1st']]),
            ]])
            ->assertSessionHasErrors("meetings.{$a->id}.recurrence");
    }

    public function test_business_topic_forces_closed_type(): void
    {
        $a = $this->meeting($this->group);

        $this->actingAs($this->admin)
            ->put(route('group.meetings.update', $this->group), ['meetings' => [
                $a->id => $this->row(['id' => $a->id, 'type' => 'open', 'topics' => [$this->business->id]]),
            ]])
            ->assertSessionHasNoErrors();

        $this->assertSame('closed', $a->fresh()->type);
        $this->assertSame($this->business->id, $a->fresh()->topic_id);
    }

    public function test_end_time_must_be_after_start_time(): void
    {
        $a = $this->meeting($this->group);

        $this->actingAs($this->admin)
            ->put(route('group.meetings.update', $this->group), ['meetings' => [
                $a->id => $this->row(['id' => $a->id, 'start_time' => '19:00', 'end_time' => '18:00']),
            ]])
            ->assertSessionHasErrors("meetings.{$a->id}.end_time");
    }
}
