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
            'fields.*.options' => 'nullable|string', // comma separated options or columns
            'fields.*.placeholder' => 'nullable|string|max:255',
            'fields.*.description' => 'nullable|string|max:1000',
            'fields.*.bold' => 'nullable|boolean',
            'fields.*.italic' => 'nullable|boolean',
            'fields.*.align' => 'nullable|string|in:left,center,right',
        ];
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
     * updated in place so existing submissions still match them; fields
     * missing from the list are deleted.
     */
    public function syncFields(CustomForm $form, array $fields): void
    {
        $existing = $form->fields()->get()->keyBy('id');
        $kept = [];

        foreach ($fields as $index => $fieldData) {
            $attributes = [
                'label' => $fieldData['label'],
                'type' => $fieldData['type'],
                'required' => ! empty($fieldData['required']),
                'options' => $this->fieldOptions($fieldData),
                'sort_order' => $index,
            ];

            $fieldId = ! empty($fieldData['id']) ? (int) $fieldData['id'] : null;
            if ($fieldId && $existing->has($fieldId)) {
                $existing->get($fieldId)->update($attributes);
                $kept[] = $fieldId;
            } else {
                $kept[] = CustomFormField::create(['custom_form_id' => $form->id] + $attributes)->id;
            }
        }

        $form->fields()->whereNotIn('id', $kept)->delete();
    }

    /**
     * Options are typed as text: comma separated, and for selects one per
     * line with an optional "Choice: note".
     */
    public function fieldOptions(array $fieldData): array
    {
        $rawOptions = $fieldData['options'] ?? '';
        $choices = [];
        $columns = [];
        $optionNotes = [];

        if (! empty($rawOptions)) {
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
}
