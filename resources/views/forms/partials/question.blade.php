{{--
    One question of a public form. The input names (field_ID, field_ID_other,
    field_ID_answer, field_ID_details, field_ID[row][column]) are what
    PublicFormController::submit() reads.
--}}
@php
    $name = 'field_'.$field->id;
    $value = old($name);
    $placeholder = $field->options['placeholder'] ?? '';
    $help = $field->options['description'] ?? '';
    $optionNotes = $field->options['option_notes'] ?? [];
    $answer = old($name.'_answer');
    $isGroup = in_array($field->type, ['checkbox', 'yes_no_textbox', 'table', 'groups', 'cities', 'neighborhoods', 'committees', 'servicebodies'], true);
    $describedBy = trim(($help ? "help_{$field->id} " : '')."error_{$field->id}");
    $simple = [
        'text' => ['bi-pencil-square', ''],
        'number' => ['bi-hash', 'step="any" inputmode="decimal"'],
        'email' => ['bi-envelope', 'autocomplete="email" inputmode="email"'],
        'date' => ['bi-calendar3', ''],
    ];
@endphp
<div class="question w-100 {{ $error ? 'has-error' : '' }}" id="question_{{ $field->id }}" data-question="{{ $field->id }}" data-type="{{ $field->type }}"
     data-label="{{ $field->label }}" @if ($field->required) data-required @endif
     @if ($isGroup) role="group" aria-labelledby="label_{{ $field->id }}" aria-describedby="{{ $describedBy }}" @endif>
    <{{ $isGroup ? 'div' : 'label' }} class="question-label" id="label_{{ $field->id }}" @unless ($isGroup) for="input_{{ $field->id }}" @endunless>
        {{ $field->label }}@if ($field->required) <span class="text-danger" aria-hidden="true">*</span>@endif
    </{{ $isGroup ? 'div' : 'label' }}>
    @if ($help)
        <div class="question-help" id="help_{{ $field->id }}">{!! form_autolink($help) !!}</div>
    @endif

    <div class="question-control">
        @if (isset($simple[$field->type]))
            <div class="input-group-custom">
                <span class="input-icon" aria-hidden="true"><i class="bi {{ $simple[$field->type][0] }}"></i></span>
                <input type="{{ $field->type }}" id="input_{{ $field->id }}" name="{{ $name }}" class="form-control form-control-custom" value="{{ $value }}" placeholder="{{ $placeholder }}" aria-describedby="{{ $describedBy }}" {!! $simple[$field->type][1] !!} @required($field->required)>
            </div>

        @elseif ($field->type === 'textarea')
            <div class="input-group-custom align-items-start">
                <span class="input-icon mt-3" aria-hidden="true"><i class="bi bi-chat-left-text"></i></span>
                <textarea id="input_{{ $field->id }}" name="{{ $name }}" rows="4" class="form-control form-control-custom" placeholder="{{ $placeholder }}" aria-describedby="{{ $describedBy }}" @required($field->required)>{{ $value }}</textarea>
            </div>

        @elseif ($field->type === 'phone')
            <div dir="ltr">
                <input type="tel" id="input_{{ $field->id }}" name="{{ $name }}" class="form-control form-control-custom phone-input" autocomplete="tel" inputmode="tel" value="{{ $value }}" placeholder="{{ $placeholder ?: '123 456 7890' }}" aria-describedby="{{ $describedBy }}" @required($field->required)>
            </div>

        @elseif ($field->type === 'select')
            <div class="input-group-custom">
                <span class="input-icon" aria-hidden="true"><i class="bi bi-list-ul"></i></span>
                <select name="{{ $name }}" id="input_{{ $field->id }}" class="form-select form-select-custom" aria-describedby="{{ $describedBy }}" @required($field->required)>
                    <option value="">{{ $placeholder ?: __('messages.Choose') }}</option>
                    @foreach ($field->choiceList() as $option)
                        <option value="{{ $option }}" data-note="{{ $optionNotes[$option] ?? '' }}" @selected($value === (string) $option)>{{ $option }}</option>
                    @endforeach
                    <option value="__other__" @selected($value === '__other__')>{{ __('messages.Other') }} ({{ __('messages.Please specify...') }})</option>
                </select>
            </div>
            <div class="select-note-container mt-2 p-3 {{ is_string($value) && !empty($optionNotes[$value]) ? '' : 'd-none' }}" role="status" style="background: rgba(59, 130, 246, 0.08); border-inline-start: 4px solid #2563eb; border-radius: 12px;">
                <span class="d-block fw-bold small text-primary mb-1"><i class="bi bi-info-circle-fill" aria-hidden="true"></i> {{ __('messages.Important Note / Guideline') }}</span>
                <div class="select-note-text" style="line-height: 1.5; color: #1e293b;">{!! form_autolink(is_string($value) ? ($optionNotes[$value] ?? '') : '') !!}</div>
            </div>
            @include('forms.partials.other-input')

        @elseif ($field->type === 'checkbox')
            <div class="d-flex flex-column gap-2">
                @foreach ($field->choiceList() as $option)
                    <label class="form-check-tile gap-3">
                        <input type="checkbox" name="{{ $name }}[]" value="{{ $option }}" class="form-check-input choice" @checked(is_array($value) && in_array((string) $option, $value, true))>
                        <span class="fw-semibold text-secondary">{{ $option }}</span>
                    </label>
                @endforeach
            </div>

        @elseif ($field->type === 'yes_no_textbox')
            <div class="d-flex gap-2 gap-sm-3">
                @foreach (['yes', 'no'] as $choice)
                    <label class="form-check-tile flex-fill justify-content-center gap-2">
                        <input type="radio" name="{{ $name }}_answer" value="{{ $choice }}" class="form-check-input choice" @checked($answer === $choice) @required($field->required)>
                        <span class="fw-bold">{{ __('messages.'.$choice) }}</span>
                    </label>
                @endforeach
            </div>
            <div class="yes-details mt-2 {{ $answer === 'yes' ? '' : 'd-none' }}">
                <label class="form-label fw-semibold text-secondary mb-1" for="details_{{ $field->id }}">{{ $placeholder ?: __('messages.If yes, please provide details...') }}</label>
                <textarea id="details_{{ $field->id }}" name="{{ $name }}_details" rows="3" class="form-control form-control-custom">{{ old($name.'_details') }}</textarea>
            </div>

        @elseif ($field->type === 'table')
            @php
                $columns = $field->columnList();
                $rows = is_array($value) && $value ? array_values($value) : [[]];
            @endphp
            <div class="table-field-wrapper p-2 p-sm-3 rounded-4" style="background: rgba(248, 250, 252, 0.9); border: 1.5px solid #e2e8f0;">
                <table class="table table-bordered bg-white align-middle mb-2 answer-table" data-name="{{ $name }}">
                    <thead class="table-light">
                        <tr>
                            @foreach ($columns as $column)
                                <th class="small fw-bold text-dark py-2 px-3">{{ $column }}</th>
                            @endforeach
                            <th style="width: 60px;"><span class="visually-hidden">{{ __('messages.Delete Row') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $index => $row)
                            <tr>
                                @foreach ($columns as $column)
                                    <td class="p-2" data-label="{{ $column }}">
                                        <input type="text" name="{{ $name }}[{{ $index }}][{{ $column }}]" data-column="{{ $column }}" class="form-control" aria-label="{{ $column }}" value="{{ is_array($row) && is_scalar($row[$column] ?? null) ? $row[$column] : '' }}" @required($field->required && $loop->parent->first && $loop->first)>
                                    </td>
                                @endforeach
                                <td class="text-center p-2">
                                    <button type="button" class="btn btn-outline-danger rounded-circle remove-table-row-btn" title="{{ __('messages.public_form.remove_row') }}" aria-label="{{ __('messages.public_form.remove_row') }}">
                                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <button type="button" class="btn btn-outline-primary rounded-pill px-3 add-table-row-btn" style="min-height: 44px;">
                    <i class="bi bi-plus-circle me-1" aria-hidden="true"></i> {{ __('messages.Add Row') }}
                </button>
            </div>

        @else
            @include('forms.partials.lookup')
        @endif
    </div>

    <div class="question-error" id="error_{{ $field->id }}">{{ $error }}</div>
</div>
