{{--
    Permission switches by category, with a search box. Used by the user form
    (by name) and the role form (by id).

    $groups   Permission::getGrouped()
    $chosen   values that are on
    $value    the permission column sent with the form
--}}
@props(['groups', 'chosen' => [], 'value' => 'name'])
<div class="permission-picker">
    <input type="search" class="form-control mb-3" data-permission-search
           placeholder="{{ __('messages.Search permissions...') }}" aria-label="{{ __('messages.Search permissions...') }}">

    @foreach ($groups as $category)
        @continue($category['permissions']->isEmpty())
        <fieldset class="uf-category">
            <legend><i class="bi {{ $category['icon'] }}" aria-hidden="true"></i> {{ $category['title'] }}</legend>
            @foreach ($category['permissions'] as $permission)
                <label class="uf-permission" data-label="{{ $permission->display_name }}"
                       data-search="{{ mb_strtolower("{$permission->display_name} {$permission->name} {$permission->description}") }}">
                    <input type="checkbox" name="permissions[]" value="{{ $permission->{$value} }}" class="form-check-input"
                           @checked(in_array((string) $permission->{$value}, array_map('strval', $chosen), true))>
                    <i class="bi bi-lock-fill uf-lock" aria-hidden="true" hidden></i>
                    <span>
                        <span class="fw-semibold">{{ $permission->display_name }}</span>
                        <span class="uf-included" hidden></span>
                        <span class="uf-role-text">{{ $permission->description }}</span>
                    </span>
                </label>
            @endforeach
        </fieldset>
    @endforeach
    <p data-permission-none class="text-center text-muted py-3 mb-0" hidden>{{ __('messages.No permissions match your search') }}</p>
</div>

@once
<script>
document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('.permission-picker').forEach((picker) => {
    const search = picker.querySelector('[data-permission-search]');
    // Enter in the search box must not send the form around it.
    search.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
    search.addEventListener('input', () => {
        const query = search.value.trim().toLowerCase();
        picker.querySelectorAll('.uf-permission').forEach((item) => { item.hidden = !item.dataset.search.includes(query); });
        picker.querySelectorAll('.uf-category').forEach((category) => {
            category.hidden = !category.querySelector('.uf-permission:not([hidden])');
        });
        picker.querySelector('[data-permission-none]').hidden = Boolean(picker.querySelector('.uf-permission:not([hidden])'));
    });
}));
</script>
@endonce
