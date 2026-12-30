{{-- Read-only: what each permission allows and who has it. --}}
<x-layout>
    <x-backhead>{{ __('access_pages.area') }}</x-backhead>
    <div class="container access-page">
        <x-access-tabs active="guide" />

        <div class="uf-card mb-3">
            <p class="mb-1">{{ __('access_pages.guide_intro') }}</p>
            <p class="uf-hint mb-1">{{ __('access_pages.guide_admins') }}</p>
            <p class="uf-hint">{{ __('access_pages.guide_by_role') }} <a href="{{ route('roles.index') }}">{{ __('access_pages.roles') }}</a></p>
            <input type="search" id="guide-search" class="form-control"
                   placeholder="{{ __('messages.Search permissions...') }}" aria-label="{{ __('messages.Search permissions...') }}">
        </div>

        @foreach ($groupedPermissions as $category)
            @continue($category['permissions']->isEmpty())
            <section class="uf-card mb-3 guide-section">
                <h3 class="uf-heading"><i class="bi {{ $category['icon'] }}" aria-hidden="true"></i> {{ $category['title'] }}</h3>
                @each('permissions._item', $category['permissions'], 'permission')
            </section>
        @endforeach

        @if ($oldPermissions->isNotEmpty())
            <details class="uf-card mb-3 guide-section" id="guide-old">
                <summary class="uf-heading">{{ __('access_pages.old_title') }} ({{ $oldPermissions->count() }})</summary>
                <p class="uf-hint">{{ __('access_pages.old_intro') }}</p>
                @each('permissions._item', $oldPermissions, 'permission')
            </details>
        @endif
        <p id="guide-none" class="text-center text-muted py-4" role="status" hidden>{{ __('access_pages.no_match') }}</p>
    </div>

    <script>
    (function () {
        const old = document.getElementById('guide-old');
        const search = document.getElementById('guide-search');
        const filter = () => {
            const query = search.value.trim().toLowerCase();
            document.querySelectorAll('.guide-item').forEach((item) => { item.hidden = !item.dataset.search.includes(query); });
            document.querySelectorAll('.guide-section').forEach((section) => {
                section.hidden = !section.querySelector('.guide-item:not([hidden])');
            });
            if (old && query) old.open = !old.hidden;
            document.getElementById('guide-none').hidden = Boolean(document.querySelector('.guide-item:not([hidden])'));
        };
        search.addEventListener('input', filter);
        window.addEventListener('pageshow', () => { if (search.value) filter(); });
    })();
    </script>
</x-layout>
