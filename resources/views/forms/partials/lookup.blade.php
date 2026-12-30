{{-- A searchable list of groups, cities, neighbourhoods, committees or service bodies. The name is what gets saved. --}}
@php
    $locale = app()->getLocale();
    $lookupOptions = collect($entities[$field->type] ?? [])
        ->map(fn ($entity) => $locale === 'ar' ? ($entity->ar_name ?? $entity->en_name) : ($entity->en_name ?? $entity->ar_name))
        ->map(fn ($label) => ['label' => $label, 'value' => $label])
        ->push(['label' => __('messages.Other').' ('.__('messages.Please specify...').')', 'value' => '__other__'])
        ->values();
    $lookupPlaceholder = $placeholder ?: __([
        'groups' => 'messages.Select Group...',
        'cities' => 'messages.Select City...',
        'neighborhoods' => 'messages.Select Neighborhood...',
        'committees' => 'messages.Select Committee...',
        'servicebodies' => 'messages.Select Service Body...',
    ][$field->type] ?? 'messages.Choose');
    $selected = is_string($value) ? $value : '';
@endphp
<div class="vue-select-container position-relative">
    <div data-vue-app="VueSelectWrapper" data-name="{{ $name }}" data-options="{{ $lookupOptions->toJson() }}" data-placeholder="{{ $lookupPlaceholder }}" data-value="{{ $selected }}"></div>
    <input type="hidden" name="{{ $name }}" value="{{ $selected }}" class="lookup-value">
</div>
@include('forms.partials.other-input')
