<?php

namespace Tests\Feature;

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
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** A GSR adds and changes meetings of the group they run, and of no other. */
class MeetingGroupOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private User $gsr;

    private Group $own;

    private Group $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        $this->gsr = User::factory()->create()->assignRole(Role::findOrCreate('gsr', 'web'));
        Topic::forceCreate(['id' => 6, 'ar_name' => 'x', 'en_name' => 'x']);
        $this->own = $this->group($this->gsr);
        $this->other = $this->group(User::factory()->create());
    }

    private function group(User $owner): Group
    {
        $day = Day::firstOrCreate(['ar_name' => 'x', 'en_name' => 'x']);
        $body = ServiceBody::create(['ar_name' => 'x', 'en_name' => 'x', 'day_id' => $day->id, 'start_time' => '18:00', 'end_time' => '19:00', 'location' => 'x']);
        $area = Neighborhood::create(['ar_name' => 'x', 'en_name' => 'x', 'city_id' => City::create(['ar_name' => 'x', 'en_name' => 'x'])->id]);

        return Group::create([
            'ar_name' => 'x', 'en_name' => 'x', 'ar_gsr_name' => 'x', 'en_gsr_name' => 'x', 'phone' => '1', 'user_id' => $owner->id,
            'service_body_id' => $body->id, 'neighborhood_id' => $area->id, 'ar_address' => 'x', 'en_address' => 'x',
        ]);
    }

    private function onlineGroup(User $owner): DirectOnlineGroup
    {
        return DirectOnlineGroup::create(['ar_name' => 'x', 'en_name' => 'x', 'location' => 'https://zoom.us/j/1', 'user_id' => $owner->id]);
    }

    /**
     * @param  array<string, int>  $group
     * @return array<string, mixed>
     */
    private function input(array $group): array
    {
        return $group + [
            'day_id' => Day::value('id'), 'start_time' => '18:00', 'end_time' => '19:00', 'type' => 'open', 'lang' => 'arabic', 'status' => 'available', 'recurrence' => ['weekly'],
        ];
    }

    private function meeting(): Meeting
    {
        return Meeting::create(['group_id' => $this->own->id, 'topic_id' => 6, 'notes' => 'BEFORE'] + $this->input([]));
    }

    public function test_a_gsr_uses_the_form_as_it_is_for_their_own_group(): void
    {
        $this->actingAs($this->gsr);

        $this->get(route('meeting.create'))->assertOk()->assertSee('name="group_id" value="'.$this->own->id.'"', false);
        $this->post(route('meeting.store'), $this->input(['group_id' => $this->own->id]))->assertRedirect(route('dashboard'))->assertSessionHas('success');
        $meeting = $this->own->meetings()->sole();

        $this->get(route('meeting.edit', $meeting))->assertOk()->assertSee('value="'.$this->own->id.'"', false);
        $this->put(route('meeting.update', $meeting), $this->input(['group_id' => $this->own->id, 'notes' => 'AFTER']))->assertRedirect(route('dashboard'))->assertSessionHas('success');
        $this->assertSame('AFTER', $meeting->fresh()->notes);
    }

    public function test_a_gsr_cannot_add_a_meeting_to_a_group_they_do_not_run(): void
    {
        $this->actingAs($this->gsr);
        $online = $this->onlineGroup($this->other->user);

        foreach ([['group_id' => $this->other->id], ['direct_online_group_id' => $online->id], ['group_id' => $this->own->id, 'direct_online_group_id' => $online->id]] as $group) {
            $this->from(route('meeting.create'))->post(route('meeting.store'), $this->input($group))
                ->assertRedirect(route('meeting.create'))->assertSessionHas('error', __('messages.meeting_own_group_only'));
        }

        $this->get(route('meeting.create'))->assertSee(__('messages.meeting_own_group_only'));
        $this->assertDatabaseCount('meetings', 0);
    }

    public function test_a_gsr_cannot_move_their_meeting_to_another_group(): void
    {
        $this->actingAs($this->gsr);
        $meeting = $this->meeting();

        foreach ([['group_id' => $this->other->id], ['direct_online_group_id' => $this->onlineGroup($this->other->user)->id]] as $group) {
            $this->put(route('meeting.update', $meeting), $this->input($group + ['notes' => 'AFTER']))->assertSessionHas('error');
        }

        $this->assertSame([$this->own->id, null, 'BEFORE'], [$meeting->fresh()->group_id, $meeting->fresh()->direct_online_group_id, $meeting->fresh()->notes]);
    }

    public function test_a_gsr_can_add_a_meeting_to_an_online_group_they_run(): void
    {
        $online = $this->onlineGroup($this->gsr);

        $this->actingAs($this->gsr)->post(route('meeting.store'), $this->input(['direct_online_group_id' => $online->id]))->assertSessionHas('success');

        $this->assertSame(1, $online->meetings()->count());
    }

    public function test_a_super_admin_uses_any_group(): void
    {
        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('super admin', 'web')));
        $online = $this->onlineGroup($this->other->user);
        $meeting = $this->meeting();

        $this->post(route('meeting.store'), $this->input(['group_id' => $this->other->id]))->assertSessionHas('success');
        $this->post(route('meeting.store'), $this->input(['direct_online_group_id' => $online->id]))->assertSessionHas('success');
        $this->put(route('meeting.update', $meeting), $this->input(['group_id' => $this->other->id]))->assertSessionHas('success');

        $this->assertSame($this->other->id, $meeting->fresh()->group_id);
        $this->assertSame(1, $online->meetings()->count());
    }

    /** Three GSR accounts have no group yet: the form is refused, not saved without a group. */
    public function test_a_gsr_without_a_group_adds_nothing(): void
    {
        $this->own->update(['user_id' => $this->other->user_id]);

        $this->actingAs($this->gsr)->get(route('meeting.create'))->assertOk();
        $this->post(route('meeting.store'), $this->input(['group_id' => '']))->assertSessionHasErrors('group_id');
        $this->assertDatabaseCount('meetings', 0);
    }
}
