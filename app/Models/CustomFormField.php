<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomFormField extends Model
{
    protected $fillable = [
        'custom_form_id',
        'label',
        'type',
        'required',
        'options',
        'sort_order',
    ];

    protected $casts = [
        'options' => 'array',
        'required' => 'boolean',
    ];

    /** Whether people pick from a list instead of typing. */
    public function hasChoices(): bool
    {
        return in_array($this->type, ['select', 'checkbox', 'yes_no_textbox', 'groups', 'cities', 'neighborhoods', 'committees', 'servicebodies'], true);
    }

    /**
     * The choices of a select or checkbox question. The oldest forms keep them
     * directly in `options`, beside the settings.
     */
    public function choiceList(): array
    {
        $options = $this->options ?? [];

        return $options['choices'] ?? array_filter($options, 'is_int', ARRAY_FILTER_USE_KEY);
    }

    /** The column names of a table question. */
    public function columnList(): array
    {
        return $this->savedColumns() ?: [__('messages.Position'), __('messages.Date Submitted')];
    }

    /** The columns the owner typed; empty when the standard ones are used. */
    public function savedColumns(): array
    {
        $options = $this->options ?? [];
        $columns = $options['columns'] ?? $options['choices'] ?? [];
        if (empty($columns) && ! empty($options['options'])) {
            $columns = array_values(array_filter(array_map('trim', explode(',', $options['options']))));
        }

        return $columns;
    }

    public function form()
    {
        return $this->belongsTo(CustomForm::class, 'custom_form_id');
    }
}
