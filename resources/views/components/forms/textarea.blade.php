@props(['name', 'label',  'value'=>''])

@php
    $defaults = [
        'id'=>$name,
        'name'=>$name,
        'class'=>'form-control',
        'style'=>'height:100px'
];

$classes = $defaults['class'];





$defaults['class'] = $classes;

@endphp


<x-forms.label :$label :$name :for="$attributes->get('id', $name)" />

<textarea {{ $attributes->merge($defaults) }}>{{ old($name, $value) ?: new \Illuminate\Support\HtmlString(trim((string) $slot)) }}</textarea>

<x-forms.error :error="$errors->first($name)" />