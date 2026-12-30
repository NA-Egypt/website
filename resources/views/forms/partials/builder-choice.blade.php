{{-- One choice (or table column) of a question in the builder. --}}
<div class="fb-choice" data-choice>
    <input type="text" class="form-control" data-choice-field="text" @isset($name) name="{{ $name }}[text]" @endisset value="{{ $row['text'] ?? '' }}" maxlength="255" placeholder="{{ __('messages.form_builder.choice') }}" aria-label="{{ __('messages.form_builder.choice') }}">
    <input type="text" class="form-control" data-choice-field="note" data-show-for="select" @isset($name) name="{{ $name }}[note]" @endisset value="{{ $row['note'] ?? '' }}" maxlength="1000" placeholder="{{ __('messages.form_builder.note') }}" aria-label="{{ __('messages.form_builder.note') }}" @if ($type !== 'select') hidden @endif>
    <span class="fb-choice-buttons">
        <button type="button" class="btn btn-sm btn-light border" data-action="choice-up" title="{{ __('messages.form_builder.move_up') }}" aria-label="{{ __('messages.form_builder.move_up') }}"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>
        <button type="button" class="btn btn-sm btn-light border" data-action="choice-remove" title="{{ __('messages.Delete') }}" aria-label="{{ __('messages.Delete') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </span>
</div>
