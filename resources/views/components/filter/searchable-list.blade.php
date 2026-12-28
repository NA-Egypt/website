@props(['field', 'title', 'value' => '', 'empty' => null])
{{-- A long list. The button opens searchable-list-window, which shows the options of the hidden <select>. --}}
<div {{ $attributes }}>
    <button type="button" class="ms-control ms-pick-btn {{ $value !== '' ? 'is-set' : '' }}" data-pick="{{ $field }}" data-title="{{ $title }}"
            aria-haspopup="dialog" aria-label="{{ $value !== '' || $empty ? $title.': '.($value !== '' ? $value : $empty) : $title }}">
        <span>{{ $value !== '' ? $value : ($empty ?? $title) }}</span><i class="bi bi-chevron-down" aria-hidden="true"></i>
    </button>
    <select hidden wire:model.live="{{ $field }}">
        <option value="">{{ __('messages.all') }}</option>
        {{ $slot }}
    </select>
</div>
