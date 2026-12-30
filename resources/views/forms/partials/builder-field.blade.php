{{--
    One question in the form builder. Without $index it is the empty card that
    new questions are made from; resources/js/form-builder.js then names its inputs.
--}}
@php
    $index = $index ?? null;
    $card = ($card ?? []) + ['id' => null, 'label' => '', 'type' => 'text', 'required' => false, 'choices' => [], 'placeholder' => '', 'description' => '', 'bold' => false, 'italic' => false, 'align' => 'left'];
    $type = $card['type'];
    $answered = $card['id'] ? ($answers[$card['id']] ?? 0) : 0;
    $name = fn (string $key) => $index === null ? '' : 'name="fields['.$index.']['.$key.']"';
    $problems = $index === null ? [] : \Illuminate\Support\Arr::flatten($errors->get("fields.{$index}.*"));
    $open = $index === null || $problems || ! $card['id'];
    $show = fn (string $types) => 'data-show-for="'.$types.'"'.(in_array($type, explode(' ', $types), true) ? '' : ' hidden');
    $typeGroups = [
        'Standard Fields' => [
            'text' => 'Single Line Text', 'textarea' => 'Paragraph/Textarea', 'phone' => 'Phone Number', 'number' => 'Number',
            'email' => 'Email Address', 'date' => 'Date Selector', 'select' => 'Dropdown Choice (Select)', 'checkbox' => 'Checkbox Check',
            'table' => 'Table with Repeatable Rows', 'yes_no_textbox' => 'Yes / No with Textbox on Yes',
            'static_text' => 'Static Text Block', 'section_header' => 'Section Header',
        ],
        'Dynamic Database Controls' => [
            'groups' => 'Groups Select', 'cities' => 'Cities Select', 'neighborhoods' => 'Neighborhoods Select',
            'committees' => 'Service Committees Select', 'servicebodies' => 'Service Bodies Select',
        ],
    ];
    $typeNames = array_merge(...array_values($typeGroups));
    $lookups = 'groups cities neighborhoods committees servicebodies';
    $questions = 'text textarea phone number email date select checkbox table yes_no_textbox '.$lookups;
@endphp
<div class="fb-card {{ $problems ? 'fb-has-error' : '' }}" data-card data-answers="{{ $answered }}">
    <input type="hidden" data-field="id" {!! $name('id') !!} value="{{ $card['id'] }}">
    <div class="fb-card-head">
        <button type="button" class="fb-toggle" data-action="toggle" aria-expanded="{{ $open ? 'true' : 'false' }}">
            <span class="fb-number" data-number>{{ $index === null ? '' : $loop->iteration }}</span>
            <span class="fb-summary">
                <span class="fb-title" data-title>{{ $card['label'] ?: __('messages.form_builder.untitled') }}</span>
                <span class="fb-meta">
                    <span data-type-name>{{ __('messages.'.($typeNames[$type] ?? $type)) }}</span>
                    @if ($answered)
                        <span class="badge bg-info-subtle text-dark border" data-answers-badge>{{ __('messages.form_builder.answers', ['count' => $answered]) }}</span>
                    @endif
                </span>
            </span>
            <i class="bi bi-chevron-down fb-chevron" aria-hidden="true"></i>
        </button>
        <button type="button" class="btn btn-sm btn-light border" data-action="up" title="{{ __('messages.form_builder.move_up') }}" aria-label="{{ __('messages.form_builder.move_up') }}"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>
        <button type="button" class="btn btn-sm btn-light border" data-action="down" title="{{ __('messages.form_builder.move_down') }}" aria-label="{{ __('messages.form_builder.move_down') }}"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>
    </div>

    <div class="fb-card-body" data-body @if (! $open) hidden @endif>
        @foreach ($problems as $problem)
            <p class="fb-error"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> {{ $problem }}</p>
        @endforeach

        <div class="row g-3">
            <div class="col-md-7">
                <label class="fb-label"><span>{{ __('messages.Field Label / Name') }}</span>
                    <input type="text" class="form-control" data-field="label" {!! $name('label') !!} value="{{ $card['label'] }}" maxlength="255" placeholder="{{ __('messages.e.g. Your Name') }}" required>
                </label>
            </div>
            <div class="col-md-5">
                <label class="fb-label"><span>{{ __('messages.Field Input Type') }}</span>
                    {{-- People have answered: another type would make those answers unreadable. --}}
                    <select class="form-select" data-type-select @if ($answered) disabled @else data-field="type" {!! $name('type') !!} @endif required>
                        @foreach ($typeGroups as $group => $types)
                            <optgroup label="{{ __('messages.'.$group) }}">
                                @foreach ($types as $value => $text)
                                    <option value="{{ $value }}" @selected($type === $value)>{{ __('messages.'.$text) }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </label>
                @if ($answered)
                    <input type="hidden" data-field="type" {!! $name('type') !!} value="{{ $type }}">
                    <p class="fb-help"><i class="bi bi-lock-fill" aria-hidden="true"></i> {{ __('messages.form_builder.type_locked') }}</p>
                @endif
            </div>

            <div class="col-12" {!! $show($questions) !!}>
                <label class="fb-switch form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" data-field="required" {!! $name('required') !!} value="1" @checked($card['required'])>
                    <span>{{ __('messages.Required') }}</span>
                </label>
            </div>

            <div class="col-12" {!! $show('select checkbox table') !!} role="group" aria-label="{{ __('messages.form_builder.choices') }}">
                <span class="fb-group-title">
                    <span {!! $show('select checkbox') !!}>{{ __('messages.form_builder.choices') }}</span>
                    <span {!! $show('table') !!}>{{ __('messages.form_builder.columns') }}</span>
                </span>
                <div data-choices>
                    @foreach (array_values($card['choices']) as $i => $row)
                        @include('forms.partials.builder-choice', ['row' => $row, 'type' => $type, 'name' => $index === null ? null : "fields[{$index}][choices][{$i}]"])
                    @endforeach
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-action="choice-add">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    <span {!! $show('select checkbox') !!}>{{ __('messages.form_builder.add_choice') }}</span>
                    <span {!! $show('table') !!}>{{ __('messages.form_builder.add_column') }}</span>
                </button>
                <p class="fb-help">{{ __('messages.form_builder.choices_help') }}</p>
            </div>

            <div class="col-md-6" {!! $show('text textarea phone number email date select checkbox yes_no_textbox '.$lookups) !!}>
                <label class="fb-label">
                    <span {!! $show('text textarea phone number email date select checkbox '.$lookups) !!}>{{ __('messages.Field Placeholder') }}</span>
                    <span {!! $show('yes_no_textbox') !!}>{{ __('messages.form_builder.details_label') }}</span>
                    <input type="text" class="form-control" data-field="placeholder" {!! $name('placeholder') !!} value="{{ $card['placeholder'] }}" maxlength="255" placeholder="{{ __('messages.form_placeholder_example') }}">
                </label>
            </div>
            <div class="col-md-6">
                <label class="fb-label"><span>{{ __('messages.Field Description / Help Text') }}</span>
                    <input type="text" class="form-control" data-field="description" {!! $name('description') !!} value="{{ $card['description'] }}" maxlength="1000" placeholder="{{ __('messages.form_help_example') }}">
                </label>
            </div>

            <div class="col-12" {!! $show('static_text') !!}>
                <div class="fb-format">
                    <label class="fb-switch form-check"><input class="form-check-input" type="checkbox" data-field="bold" {!! $name('bold') !!} value="1" @checked($card['bold'])> <span>{{ __('messages.Bold') }}</span></label>
                    <label class="fb-switch form-check"><input class="form-check-input" type="checkbox" data-field="italic" {!! $name('italic') !!} value="1" @checked($card['italic'])> <span>{{ __('messages.Italic') }}</span></label>
                    <label class="fb-inline"><span>{{ __('messages.Alignment') }}</span>
                        <select class="form-select form-select-sm" data-field="align" {!! $name('align') !!}>
                            @foreach (['left' => 'Left', 'center' => 'Center', 'right' => 'Right'] as $value => $text)
                                <option value="{{ $value }}" @selected($card['align'] === $value)>{{ __('messages.'.$text) }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>
        </div>

        <div class="fb-card-actions">
            <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3" data-action="insert"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('messages.form_builder.insert_below') }}</button>
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" data-action="duplicate"><i class="bi bi-files" aria-hidden="true"></i> {{ __('messages.Duplicate') }}</button>
            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3" data-action="remove"><i class="bi bi-trash" aria-hidden="true"></i> {{ __('messages.Delete') }}</button>
        </div>
    </div>
</div>
