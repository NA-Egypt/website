<?php

namespace App\Http\Controllers;

use App\Http\Requests\GroupMeetingsRequest;
use App\Models\Day;
use App\Models\Group;
use App\Models\Meeting;
use App\Models\Option;
use App\Models\Topic;
use App\Services\MeetingWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Super-admin bulk editing of all meetings of a single group:
 * edit existing ones, add new ones and delete some, saved in one submit.
 */
class GroupMeetingsController extends Controller
{
    public function edit(Group $group)
    {
        Gate::authorize('is-super-admin');

        $meetings = $group->meetings()
            ->with(['topics', 'options'])
            ->orderBy('day_id')
            ->orderBy('start_time')
            ->get();

        return view('meeting.group-bulk-edit', [
            'group' => $group,
            'meetings' => $meetings,
            'topics' => Topic::all(),
            'days' => Day::all(),
            'options' => Option::all(),
        ]);
    }

    public function update(GroupMeetingsRequest $request, Group $group, MeetingWriter $writer)
    {
        $rows = $request->validated('meetings') ?? [];

        // Apply business rules to every row first so nothing is saved if any row is invalid.
        $errors = [];
        $prepared = [];
        foreach ($rows as $index => $row) {
            if (! empty($row['_delete'])) {
                $prepared[$index] = $row;

                continue;
            }

            [$rowErrors, $fields] = $writer->prepare($row);
            foreach ($rowErrors as $field => $message) {
                $errors["meetings.$index.$field"] = $message;
            }
            $prepared[$index] = $fields;
        }

        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        $existing = $group->meetings()->get()->keyBy('id');

        DB::transaction(function () use ($prepared, $existing, $group, $writer) {
            foreach ($prepared as $row) {
                $meeting = ! empty($row['id']) ? $existing->get((int) $row['id']) : null;

                if (! empty($row['_delete'])) {
                    $meeting?->delete();

                    continue;
                }

                $row['group_id'] = $group->id;
                $row['direct_online_group_id'] = null;
                $writer->save($meeting ?? new Meeting, $row);
            }
        });

        return redirect()
            ->route('searches.meeting', $group->id)
            ->with('success', __('messages.meetings_bulk_saved'));
    }
}
