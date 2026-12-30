<?php

namespace App\Services\CustomForms;

use App\Models\CustomForm;
use App\Models\CustomFormField;

/**
 * Turns the form builder's request data into a saved form and fields.
 */
class CustomFormEditor
{
    /** Most notification addresses a form may have. */
    public const MAX_NOTIFICATION_EMAILS = 3;

    /**
     * Validation rules shared by create and update.
     */
    public static function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'type' => 'required|in:survey,event_registration,service_position_application,suggestions',
            'status' => 'required|in:draft,published,unpublished,archived',
            'settings' => 'nullable|array',
            'settings.icon' => 'nullable|string|max:50',
            'settings.emails' => 'nullable|string|max:1000',
            'settings.subtitle' => 'nullable|string|max:255',
            'fields' => 'nullable|array',
            'fields.*.label' => 'required|string|max:255',
            'fields.*.type' => 'required|string',
            'fields.*.required' => 'nullable|boolean',
            // Choices or columns: one entry each from the builder, or comma separated text.
            'fields.*.choices' => 'nullable|array',
            'fields.*.choices.*.text' => 'nullable|string|max:255',
            'fields.*.choices.*.note' => 'nullable|string|max:1000',
            'fields.*.options' => 'nullable|string',
            'fields.*.placeholder' => 'nullable|string|max:255',
            'fields.*.description' => 'nullable|string|max:1000',
            'fields.*.bold' => 'nullable|boolean',
            'fields.*.italic' => 'nullable|boolean',
            'fields.*.align' => 'nullable|string|in:left,center,right',
            'removed' => 'nullable|array',
            'removed.*' => 'integer',
        ];
    }

    /** What the messages call each input, instead of "fields.0.label". */
    public static function attributes(): array
    {
        return [
            'title' => __('messages.Form Title'),
            'settings.subtitle' => __('messages.Form Subtitle'),
            'settings.emails' => __('messages.Notification Emails'),
            'fields.*.label' => __('messages.Field Label / Name'),
            'fields.*.type' => __('messages.Field Input Type'),
            'fields.*.placeholder' => __('messages.Field Placeholder'),
            'fields.*.description' => __('messages.Field Description / Help Text'),
            'fields.*.choices.*.text' => __('messages.form_builder.choice'),
            'fields.*.choices.*.note' => __('messages.form_builder.note'),
        ];
    }

    /**
     * The builder's cards: what was typed when the form comes back with an
     * error, otherwise the saved questions. Keys match the error messages.
     */
    public function cards(?CustomForm $form, ?array $typed = null): array
    {
        if ($typed !== null) {
            return array_map(fn (array $field) => [
                'id' => $field['id'] ?? null,
                'label' => $field['label'] ?? '',
                'type' => $field['type'] ?? 'text',
                'required' => ! empty($field['required']),
                'choices' => $this->choiceRows($field),
            ] + $this->fieldOptions($field), array_filter($typed, 'is_array'));
        }

        return $form === null ? [] : $form->fields->map(function (CustomFormField $field) {
            $options = $field->options ?? [];
            $choices = $field->type === 'table' ? $field->savedColumns() : $field->choiceList();

            return [
                'id' => $field->id,
                'label' => $field->label,
                'type' => $field->type,
                'required' => $field->required,
                'choices' => array_map(
                    fn ($choice) => ['text' => (string) $choice, 'note' => $options['option_notes'][$choice] ?? ''],
                    array_values(array_filter($choices, 'is_scalar'))
                ),
                'placeholder' => $options['placeholder'] ?? null,
                'description' => $options['description'] ?? null,
                'bold' => ! empty($options['bold']),
                'italic' => ! empty($options['italic']),
                'align' => $options['align'] ?? 'left',
            ];
        })->values()->all();
    }

    /**
     * Normalise settings: `emails` becomes a list of up to three valid,
     * unique addresses, split on new lines, commas, semicolons or spaces.
     */
    public function settings(array $settings): array
    {
        $raw = $settings['emails'] ?? [];
        $emails = [];
        foreach (is_array($raw) ? $raw : [$raw] as $item) {
            if (! is_string($item)) {
                continue;
            }
            foreach (preg_split('/[\r\n,;،\s]+/', $item, -1, PREG_SPLIT_NO_EMPTY) as $email) {
                $email = trim($email);
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $emails[] = $email;
                }
            }
        }

        $settings['emails'] = array_slice(array_values(array_unique($emails)), 0, self::MAX_NOTIFICATION_EMAILS);

        return $settings;
    }

    /**
     * Save the builder's fields in order. Fields that keep their `id` are
     * updated in place so existing submissions still match them, and a field
     * people have answered keeps its type.
     *
     * The builder names the fields it removed. Any other missing field was
     * added elsewhere in the meantime, and stays. Without that list (null),
     * every missing field is deleted.
     */
    public function syncFields(CustomForm $form, array $fields, ?array $removed = null): void
    {
        $existing = $form->fields()->get()->keyBy('id');
        $answers = $existing->isEmpty() ? [] : $form->answerCounts();
        $kept = [];

        foreach ($fields as $index => $fieldData) {
            $fieldId = ! empty($fieldData['id']) ? (int) $fieldData['id'] : null;
            if ($fieldId && $existing->has($fieldId) && isset($answers[$fieldId])) {
                $fieldData['type'] = $existing->get($fieldId)->type;
            }

            $attributes = [
                'label' => $fieldData['label'],
                'type' => $fieldData['type'],
                'required' => ! empty($fieldData['required']),
                'options' => $this->fieldOptions($fieldData),
                'sort_order' => $index,
            ];

            if ($fieldId && $existing->has($fieldId)) {
                $existing->get($fieldId)->update($attributes);
                $kept[] = $fieldId;
            } else {
                $kept[] = CustomFormField::create(['custom_form_id' => $form->id] + $attributes)->id;
            }
        }

        $gone = $existing->keys()->diff($kept);
        if ($removed !== null) {
            $gone = $gone->intersect(array_map('intval', $removed));
        }
        $form->fields()->whereIn('id', $gone->all())->delete();
    }

    /**
     * The settings saved with a field. Choices come as a list, or as text:
     * comma separated, and for selects one per line with an optional
     * "Choice: note".
     */
    public function fieldOptions(array $fieldData): array
    {
        $rawOptions = $fieldData['options'] ?? '';
        $choices = [];
        $columns = [];
        $optionNotes = [];

        if (is_array($fieldData['choices'] ?? null)) {
            foreach (in_array($fieldData['type'] ?? '', ['select', 'checkbox', 'table'], true) ? $this->choiceRows($fieldData) : [] as $row) {
                if ($row['text'] === '' || in_array($row['text'], $choices, true)) {
                    continue;
                }
                $choices[] = $row['text'];
                if ($row['note'] !== '' && $fieldData['type'] === 'select') {
                    $optionNotes[$row['text']] = $row['note'];
                }
            }
            $columns = $choices;
            $rawOptions = implode(', ', array_map(
                fn (string $choice) => isset($optionNotes[$choice]) ? $choice.': '.$optionNotes[$choice] : $choice,
                $choices
            ));
        } elseif (! empty($rawOptions)) {
            if (($fieldData['type'] ?? '') === 'select') {
                $items = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $rawOptions))));
                foreach ($items as $item) {
                    if (str_contains($item, ':')) {
                        [$optName, $optNote] = array_map('trim', explode(':', $item, 2));
                        if (! empty($optName)) {
                            $choices[] = $optName;
                            if (! empty($optNote)) {
                                $optionNotes[$optName] = $optNote;
                            }
                        }
                    } else {
                        $choices[] = $item;
                    }
                }
            } else {
                $choices = array_values(array_filter(array_map('trim', explode(',', $rawOptions))));
            }
            $columns = $choices;
        }

        return [
            'choices' => $choices,
            'columns' => $columns,
            'option_notes' => $optionNotes,
            'raw_options' => $rawOptions,
            'placeholder' => $fieldData['placeholder'] ?? null,
            'description' => $fieldData['description'] ?? null,
            'bold' => ! empty($fieldData['bold']),
            'italic' => ! empty($fieldData['italic']),
            'align' => $fieldData['align'] ?? 'left',
        ];
    }

    /** @return list<array{text: string, note: string}> */
    private function choiceRows(array $fieldData): array
    {
        if (! is_array($fieldData['choices'] ?? null)) {
            $options = $this->fieldOptions($fieldData);

            return array_map(fn (string $choice) => ['text' => $choice, 'note' => $options['option_notes'][$choice] ?? ''], $options['choices']);
        }

        return array_values(array_map(fn ($row) => [
            'text' => trim((string) ($row['text'] ?? '')),
            'note' => trim((string) ($row['note'] ?? '')),
        ], array_filter($fieldData['choices'], 'is_array')));
    }
}
