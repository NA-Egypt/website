<?php

namespace App\Services\CustomForms;

use App\Models\City;
use App\Models\CustomForm;
use App\Models\CustomFormField;
use App\Models\CustomFormSubmission;
use App\Models\Group;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\ServiceCommittee;
use DateInterval;
use DateTime;
use Illuminate\Support\Collection;

/**
 * Builds a form's report charts and the text shown for answers in exports.
 */
class CustomFormReport
{
    /** Field types that pick a record from another table, and that table's model. */
    private const LOOKUP_MODELS = [
        'groups' => Group::class,
        'cities' => City::class,
        'neighborhoods' => Neighborhood::class,
        'committees' => ServiceCommittee::class,
        'servicebodies' => ServiceBody::class,
    ];

    private const CHARTED_TYPES = ['select', 'checkbox', 'date', 'yes_no_textbox', 'groups', 'cities', 'neighborhoods', 'committees', 'servicebodies'];

    /** Keys the builder stores among select/checkbox options that are not choices. */
    private const OPTION_META_KEYS = ['placeholder', 'description', 'bold', 'italic', 'align'];

    private const AGE_BRACKETS = [
        'under 30 days' => 30,
        'under 60 days' => 60,
        'under 90 days' => 90,
        'under 6 months' => 180,
        'under 1 year' => 365,
        '1-5 Years' => 365 * 5,
        '5-10 years' => 365 * 10,
        '10+ years' => PHP_INT_MAX,
    ];

    /**
     * One chart per chartable field, keyed by field id.
     *
     * @param  Collection<int, CustomFormSubmission>  $submissions
     */
    public function chartData(CustomForm $form, Collection $submissions): array
    {
        $names = $this->lookupNames($form);
        $charts = [];

        foreach ($form->fields as $field) {
            if (! in_array($field->type, self::CHARTED_TYPES, true)) {
                continue;
            }

            $answers = $submissions
                ->map(fn ($submission) => $submission->data[$field->id] ?? null)
                ->filter(fn ($value) => $value !== null && $value !== '');

            $chart = match ($field->type) {
                'date' => $this->dateChart($answers),
                'yes_no_textbox' => $this->yesNoChart($answers),
                default => $this->countChart($field, $answers, $names[$field->type] ?? null),
            };

            if ($chart !== null) {
                $charts[$field->id] = ['field_id' => $field->id, 'label' => $field->label, 'type' => $field->type] + $chart;
            }
        }

        return $charts;
    }

    /**
     * The text for one answer in a CSV export.
     */
    public function answerText(CustomFormField $field, mixed $value, string $missing): string
    {
        $value ??= $missing;

        if (is_array($value)) {
            return match ($field->type) {
                'yes_no_textbox' => $this->yesNoText($value),
                'table' => $this->tableText($value),
                default => implode(', ', $value),
            };
        }

        if ($field->type === 'date' && ! empty($value) && $value !== '-' && strtotime($value)) {
            $date = new DateTime($value);
            $now = now()->toDateTime();

            $elapsed = $date > $now
                ? (app()->getLocale() === 'ar' ? 'في المستقبل' : 'in the future')
                : '('.$this->durationText($date->diff($now)).')';

            return "{$value} {$elapsed}";
        }

        return (string) $value;
    }

    private function countChart(CustomFormField $field, Collection $answers, ?array $names): ?array
    {
        $counts = [];
        if (in_array($field->type, ['select', 'checkbox'], true)) {
            foreach ($this->choices($field) as $choice) {
                $counts[$choice] = 0;
            }
        }

        foreach ($answers as $value) {
            if (! is_array($value)) {
                $counts[$value] = ($counts[$value] ?? 0) + 1;

                continue;
            }
            foreach ($value as $choice) {
                if ($choice !== null && $choice !== '' && is_string($choice)) {
                    $counts[$choice] = ($counts[$choice] ?? 0) + 1;
                }
            }
        }

        if ($counts === []) {
            return null;
        }

        $labels = $names === null
            ? array_keys($counts)
            : array_map(fn ($id) => $names[$id] ?? "#$id", array_keys($counts));

        return ['labels' => $labels, 'data' => array_values($counts)];
    }

    private function yesNoChart(Collection $answers): array
    {
        $yes = __('messages.yes');
        $no = __('messages.no');
        $counts = [$yes => 0, $no => 0];

        foreach ($answers as $value) {
            $answer = is_array($value) ? ($value['answer'] ?? null) : $value;
            if ($answer === 'yes') {
                $counts[$yes]++;
            } elseif ($answer === 'no') {
                $counts[$no]++;
            }
        }

        return ['labels' => array_keys($counts), 'data' => array_values($counts)];
    }

    /**
     * How long ago each date answer was (e.g. a clean date), bucketed.
     */
    private function dateChart(Collection $answers): ?array
    {
        $now = now()->toDateTime();
        $brackets = array_fill_keys(array_keys(self::AGE_BRACKETS), 0);
        $totalDays = 0;
        $entries = 0;
        $newest = $oldest = null;

        foreach ($answers as $value) {
            if (! strtotime($value)) {
                continue;
            }

            $date = new DateTime($value);
            $interval = $date->diff($now);
            $future = $date > $now;
            $days = $future ? 0 : $interval->days;
            $text = $future ? $this->durationParts(0, 0, 0) : $this->durationText($interval);

            $totalDays += $days;
            $entries++;

            if ($newest === null || $days < $newest[0]) {
                $newest = [$days, $text];
            }
            if ($oldest === null || $days > $oldest[0]) {
                $oldest = [$days, $text];
            }

            foreach (self::AGE_BRACKETS as $bracket => $limit) {
                if ($days < $limit) {
                    $brackets[$bracket]++;
                    break;
                }
            }
        }

        if ($entries === 0) {
            return null;
        }

        // Summed in 365-day years and 30-day months.
        $remainder = $totalDays % 365;

        return [
            'total_entries' => $entries,
            'exact_total' => $this->durationParts(intdiv($totalDays, 365), intdiv($remainder, 30), $remainder % 30),
            'newest_elapsed' => $newest[1],
            'oldest_elapsed' => $oldest[1],
            'labels' => array_keys($brackets),
            'data' => array_values($brackets),
        ];
    }

    private function durationText(DateInterval $interval): string
    {
        return $this->durationParts($interval->y, $interval->m, $interval->d);
    }

    private function durationParts(int $years, int $months, int $days): string
    {
        return sprintf(
            app()->getLocale() === 'ar' ? '%d سنة، %d شهر، %d يوم' : '%d years, %d months, %d days',
            $years, $months, $days
        );
    }

    private function yesNoText(array $value): string
    {
        $answer = $value['answer'] ?? '';
        $details = $value['details'] ?? '';
        $text = match ($answer) {
            'yes' => __('messages.yes'),
            'no' => __('messages.no'),
            default => $answer,
        };

        return $text.($details ? ' ('.__('messages.Details / Explanation').": {$details})" : '');
    }

    private function tableText(array $rows): string
    {
        $lines = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $cells = [];
                foreach ($row as $column => $cell) {
                    $cells[] = "{$column}: {$cell}";
                }
                $lines[] = '['.implode(', ', $cells).']';
            }
        }

        return implode(' ; ', $lines);
    }

    /**
     * @return list<string>
     */
    private function choices(CustomFormField $field): array
    {
        $options = $field->options;
        $choices = $options['choices'] ?? (is_array($options) ? $options : []);

        return array_values(array_filter(
            $choices,
            fn ($value, $key) => ! in_array($key, self::OPTION_META_KEYS, true) && ! in_array($value, self::OPTION_META_KEYS, true),
            ARRAY_FILTER_USE_BOTH
        ));
    }

    /**
     * Names for the lookup field types this form uses, in the current language.
     *
     * @return array<string, array<int|string, string>>
     */
    private function lookupNames(CustomForm $form): array
    {
        $column = app()->getLocale() === 'ar' ? 'ar_name' : 'en_name';
        $names = [];

        foreach ($form->fields as $field) {
            $model = self::LOOKUP_MODELS[$field->type] ?? null;
            if ($model && ! isset($names[$field->type])) {
                $names[$field->type] = $model::pluck($column, 'id')->toArray();
            }
        }

        return $names;
    }
}
