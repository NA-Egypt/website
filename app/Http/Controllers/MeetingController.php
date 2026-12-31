<?php

namespace App\Http\Controllers;

use App\Http\Requests\MeetingRequest;
use App\Models\Day;
use App\Models\DirectOnlineGroup;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Option;
use App\Models\Topic;
use App\Services\MeetingWriter;
use App\Traits\PaginatesDataTables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MeetingController extends Controller
{
    use PaginatesDataTables;

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Meeting::class);

        if ($request->wantsJson() || $request->ajax()) {
            $query = Meeting::with(['group.serviceBody', 'group.neighborhood', 'directOnlineGroup', 'topic', 'day', 'options']);

            if ($request->filled('day_id')) {
                $query->where('day_id', $request->input('day_id'));
            }

            if ($request->filled('type')) {
                if ($request->input('type') === 'in_person') {
                    $query->whereNotNull('group_id');
                } elseif ($request->input('type') === 'online') {
                    $query->whereNotNull('direct_online_group_id');
                }
            }

            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }

            $meetings = $this->paginateDataTable($query, $request, [
                'group.en_name', 'group.ar_name',
                'directOnlineGroup.en_name', 'directOnlineGroup.ar_name',
                'day.ar_name', 'day.en_name', 'topic.ar_name', 'topic.en_name',
            ]);

            $locale = app()->getLocale();
            $meetings->getCollection()->transform(function ($m) use ($locale) {
                $m->group_name = $m->groupOrDirect ? ($locale === 'ar' ? ($m->groupOrDirect->ar_name ?: $m->groupOrDirect->en_name) : ($m->groupOrDirect->en_name ?: $m->groupOrDirect->ar_name)) : 'N/A';
                $m->group_subname = $m->groupOrDirect ? ($locale === 'ar' ? $m->groupOrDirect->en_name : $m->groupOrDirect->ar_name) : '';
                $m->group_type = $m->direct_online_group_id ? 'online' : 'in_person';
                $m->topic_name = $m->topic ? ($locale === 'ar' ? ($m->topic->ar_name ?: $m->topic->en_name) : ($m->topic->en_name ?: $m->topic->ar_name)) : 'N/A';

                $dayStr = $locale === 'ar' ? $m->day->ar_name : $m->day->en_name;
                if (! empty($m->recurrence) && ! in_array('weekly', $m->recurrence)) {
                    $m->day_name = $m->formatted_recurrence.' - '.$dayStr;
                } else {
                    $m->day_name = $dayStr;
                }

                $m->from_time = $m->formatted_start_time;
                $m->to_time = $m->formatted_end_time;
                $m->duration_label = $m->duration;
                $m->status_label = $locale === 'ar' ? __('messages.'.$m->status) : ucfirst($m->status);
                $m->options_labels = $m->options ? $m->options->pluck($locale.'_name')->filter()->values()->all() : [];
                $m->zoom_link = $m->directOnlineGroup ? $m->directOnlineGroup->location : null;
                $m->location_address = $m->group ? ($locale === 'ar' ? ($m->group->ar_address ?: $m->group->en_address) : ($m->group->en_address ?: $m->group->ar_address)) : null;
                $m->map_location = $m->group ? $m->group->location : null;

                return $m;
            });

            return response()->json($meetings);
        }

        $kpiStats = $this->kpiStats();

        $days = Day::all(['id', 'ar_name', 'en_name']);

        return view('meeting.index', [
            'meetings' => collect(),
            'kpiStats' => $kpiStats,
            'days' => $days,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        Gate::authorize('create', Meeting::class);
        $topics = Topic::all();
        $groups = Group::all();
        $directOnlineGroups = DirectOnlineGroup::all();
        $days = Day::all();
        $options = Option::all();

        $group_id = null;

        // If user is not super admin, get their assigned group
        if (auth()->user()->cannot('is-super-admin')) {
            $group = Group::whereHas('user', function ($q) {
                $q->where('email', auth()->user()->email);
            })->first();

            if ($group) {
                $group_id = $group->id;
            }
        }

        return view('meeting.create', [
            'topics' => $topics,
            'groups' => $groups,
            'directOnlineGroups' => $directOnlineGroups,
            'days' => $days,
            'options' => $options,
            'group_id' => $group_id,
        ]);
    }

    //    public function create()
    //    {
    //        $topics = Topic::all();
    //
    //        $groups = Group::all();
    //
    //        $days = Day::all();
    //
    //        $options = Option::all();
    //
    //
    //        return view('meeting.create', [
    //
    //            'topics'    => $topics,
    //            'groups'    => $groups,
    //            'days'      => $days,
    //            'options'   => $options
    //        ]);
    //    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(MeetingRequest $request, MeetingWriter $writer)
    {
        Gate::authorize('create', Meeting::class);

        if (! $this->runsGroupsOf($request)) {
            return back()->with('error', __('messages.meeting_own_group_only'))->withInput();
        }

        [$errors, $fields] = $writer->prepare($request->validated());
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        $writer->save(new Meeting, $fields);

        if (auth()->user()->hasRole('super admin')) {
            return redirect()->route('meeting.index')->with('success', __('messages.meeting_created_success'));
        }

        return redirect()->route('dashboard')->with('success', __('messages.meeting_created_success'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Meeting $meeting)
    {
        Gate::authorize('update', $meeting);
        $topics = Topic::all();
        $groups = Group::all();
        $directOnlineGroups = DirectOnlineGroup::all();
        $days = Day::all();
        $options = Option::all();

        return view('meeting.edit', [
            'topics' => $topics,
            'groups' => $groups,
            'directOnlineGroups' => $directOnlineGroups,
            'days' => $days,
            'meeting' => $meeting,
            'options' => $options,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(MeetingRequest $request, Meeting $meeting, MeetingWriter $writer)
    {
        Gate::authorize('update', $meeting);
        if (! $this->runsGroupsOf($request)) {
            return back()->with('error', __('messages.meeting_own_group_only'))->withInput();
        }

        [$errors, $fields] = $writer->prepare($request->validated());
        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        $writer->save($meeting, $fields);

        if (auth()->user()->hasRole('super admin')) {
            return redirect()->route('meeting.index')->with('success', __('messages.meeting_updated_success'));
        }

        return redirect()->route('dashboard')->with('success', __('messages.meeting_updated_success'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Meeting $meeting, Request $request)
    {
        Gate::authorize('delete', $meeting);
        $meeting->delete();

        $undoUrl = route('meeting.restore', $meeting->id);
        if ($request->hasSession()) {
            $request->session()->flash('undo_url', $undoUrl);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => __('messages.meeting_deleted_success'),
                'undo_url' => $undoUrl,
                'kpi' => $this->kpiStats(),
            ]);
        }

        if (auth()->user()->hasRole('super admin')) {
            return redirect()->route('meeting.index')
                ->with('success', __('messages.meeting_deleted_success'))
                ->with('undo_url', $undoUrl);
        }

        return redirect()->route('dashboard')
            ->with('success', __('messages.meeting_deleted_success'))
            ->with('undo_url', $undoUrl);
    }

    public function restore(Request $request, $id)
    {
        $meeting = Meeting::withTrashed()->findOrFail($id);
        Gate::authorize('delete', $meeting);
        $meeting->restore();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'message' => __('messages.flash.undo.restored_success')]);
        }

        return redirect()->back()->with('success', __('messages.flash.undo.restored_success'));
    }

    /** Whether the person runs the group, or online group, the meeting is being saved to. */
    private function runsGroupsOf(MeetingRequest $request): bool
    {
        $user = $request->user();
        if ($user->hasRole('super admin')) {
            return true;
        }

        $groupId = $request->validated('group_id');
        $onlineGroupId = $request->validated('direct_online_group_id');

        return (! $groupId || Group::whereKey($groupId)->where('user_id', $user->id)->exists())
            && (! $onlineGroupId || DirectOnlineGroup::whereKey($onlineGroupId)->where('user_id', $user->id)->exists());
    }

    /**
     * KPI card counts for the meetings page, counting distinct meeting slots.
     */
    private function kpiStats(): array
    {
        return [
            'total_meetings' => Meeting::countDistinctSlots(Meeting::query()),
            'in_person_meetings' => Meeting::countDistinctSlots(Meeting::whereNotNull('group_id')),
            'online_meetings' => Meeting::countDistinctSlots(Meeting::whereNotNull('direct_online_group_id')),
            'active_meetings' => Meeting::countDistinctSlots(Meeting::where('status', 'available')),
        ];
    }
}
