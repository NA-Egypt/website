<?php

namespace App\Services;

use App\Models\Meeting;
use App\Models\Topic;

/**
 * Shared business rules + persistence for a single meeting, used by the
 * single-meeting create/edit forms and the per-group bulk edit form.
 */
class MeetingWriter
{
    public const DEFAULT_TOPIC_ID = 6;

    private ?int $businessTopicId = null;

    private bool $businessTopicLoaded = false;

    /**
     * Apply business rules to validated fields.
     *
     * Returns [errors, normalizedFields]. When errors is non-empty the fields
     * must not be saved. Errors are keyed by field name ('recurrence', 'topics').
     *
     * @return array{0: array<string, string>, 1: array<string, mixed>}
     */
    public function prepare(array $fields): array
    {
        $errors = [];
        $recurrence = $fields['recurrence'] ?? [];

        if (in_array('weekly', $recurrence) && count($recurrence) > 1) {
            $errors['recurrence'] = 'Weekly recurrence cannot be selected with specific weeks.';
        }

        $topics = empty($fields['topics']) ? [self::DEFAULT_TOPIC_ID] : array_values($fields['topics']);

        $businessTopicId = $this->businessTopicId();
        if ($businessTopicId && in_array($businessTopicId, $topics)) {
            if (count($topics) > 1) {
                $errors['topics'] = __('messages.group_business_meeting_exclusive');
            }
            $fields['type'] = 'closed';
        }

        $fields['topics'] = $topics;

        return [$errors, $fields];
    }

    /**
     * Persist prepared fields onto the meeting and sync its relations.
     */
    public function save(Meeting $meeting, array $fields): Meeting
    {
        $topics = $fields['topics'];

        $meeting->fill([
            'group_id' => $fields['group_id'] ?? null,
            'direct_online_group_id' => $fields['direct_online_group_id'] ?? null,
            'topic_id' => $topics[0],
            'day_id' => $fields['day_id'],
            'start_time' => $fields['start_time'],
            'end_time' => $fields['end_time'],
            'notes' => $fields['notes'] ?? null,
            'type' => $fields['type'],
            'lang' => $fields['lang'],
            'status' => $fields['status'],
            'recurrence' => $fields['recurrence'],
        ])->save();

        $meeting->options()->sync($fields['options'] ?? []);
        $meeting->topics()->sync($topics);

        return $meeting;
    }

    private function businessTopicId(): ?int
    {
        if (! $this->businessTopicLoaded) {
            $this->businessTopicId = Topic::where('en_name', 'Group Business Meeting')->value('id');
            $this->businessTopicLoaded = true;
        }

        return $this->businessTopicId;
    }
}
