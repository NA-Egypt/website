{{-- Quick search window: Ctrl+K or the magnifier in the top bar (resources/js/quick-search.js). --}}
@php($texts = \Illuminate\Support\Arr::except(__('messages.quick_search'), ['kinds']))
<dialog id="quickSearch" class="qs" aria-label="{{ $texts['open'] }}"
        data-url="{{ route('dashboard.search') }}" data-texts="{{ json_encode($texts) }}">
    <div class="qs-box">
        <div class="qs-top">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" role="combobox" aria-expanded="true" aria-controls="quickSearchResults" aria-autocomplete="list"
                   aria-label="{{ $texts['hint'] }}" placeholder="{{ $texts['placeholder'] }}" autocomplete="off" spellcheck="false" maxlength="100">
            <button type="button" data-close aria-label="{{ $texts['close'] }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div id="quickSearchResults" class="qs-results" role="listbox" aria-label="{{ $texts['open'] }}"></div>
        <div class="visually-hidden" role="status"></div>
    </div>
</dialog>
