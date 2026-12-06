<?php

namespace App\Http\Requests;

use App\Models\Group;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates the super-admin bulk form that edits, adds and deletes
 * all meetings of one group in a single submit.
 */
class GroupMeetingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('is-super-admin');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Group $group */
        $group = $this->route('group');
        $skipDeleted = 'exclude_if:meetings.*._delete,1';

        return [
            'meetings' => 'nullable|array',
            'meetings.*.id' => [
                'nullable',
                'integer',
                'distinct',
                Rule::exists('meetings', 'id')
                    ->where('group_id', $group->id)
                    ->whereNull('deleted_at'),
            ],
            'meetings.*._delete' => 'nullable|boolean',
            'meetings.*.day_id' => [$skipDeleted, 'required', 'exists:days,id'],
            'meetings.*.start_time' => [$skipDeleted, 'required'],
            'meetings.*.end_time' => [$skipDeleted, 'required', 'after:meetings.*.start_time'],
            'meetings.*.notes' => [$skipDeleted, 'nullable', 'string'],
            'meetings.*.type' => [$skipDeleted, 'required', 'in:open,closed'],
            'meetings.*.lang' => [$skipDeleted, 'required', 'in:arabic,english'],
            'meetings.*.status' => [$skipDeleted, 'required', 'in:suspended,available'],
            'meetings.*.topics' => [$skipDeleted, 'nullable', 'array', 'max:3'],
            'meetings.*.topics.*' => [$skipDeleted, 'exists:topics,id'],
            'meetings.*.options' => [$skipDeleted, 'nullable', 'array'],
            'meetings.*.options.*' => [$skipDeleted, 'exists:options,id'],
            'meetings.*.recurrence' => [$skipDeleted, 'required', 'array'],
            'meetings.*.recurrence.*' => [$skipDeleted, 'in:weekly,1st,2nd,3rd,4th,5th,last'],
        ];
    }

    public function attributes(): array
    {
        return [
            'meetings.*.day_id' => __('messages.Day'),
            'meetings.*.start_time' => __('messages.From'),
            'meetings.*.end_time' => __('messages.To'),
            'meetings.*.recurrence' => __('messages.Recurrence'),
            'meetings.*.topics' => __('messages.Meeting Topic'),
        ];
    }
}
