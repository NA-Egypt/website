@props(['type', 'message' => '', 'undoUrl' => null, 'withUndo' => false])
@php
    $icon = ['success' => 'check-circle-fill', 'error' => 'x-octagon-fill', 'warning' => 'exclamation-triangle-fill', 'info' => 'info-circle-fill'][$type];
@endphp
<div class="na-notice na-notice-{{ $type }}" data-type="{{ $type }}" role="{{ $type === 'error' ? 'alert' : 'status' }}">
    <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>
    <span class="na-notice-text">{{ $message }}</span>
    @if ($withUndo)
        <form class="na-notice-undo" action="{{ $undoUrl }}" method="POST">
            @csrf
            <button type="submit"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> {{ __('messages.undo_action') }}</button>
        </form>
    @endif
    <button type="button" class="na-notice-close" aria-label="{{ __('messages.close') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
</div>
