{{-- The place for a field's error, filled by the server or by the page's script. --}}
<div class="error-message" id="error_{{ $field }}" data-error-for="{{ $field }}" @if (! $errors->has($field)) hidden @endif>
    <svg class="svg-icon" width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"/><path d="M7.002 11a1 1 0 1 1 2 0 1 1 0 0 1-2 0zM7.1 4.995a.905.905 0 1 1 1.8 0l-.35 3.507a.552.552 0 0 1-1.1 0z"/></svg>
    <span>{{ $errors->first($field) }}</span>
</div>
