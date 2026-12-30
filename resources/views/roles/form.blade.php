{{-- One form for adding, duplicating and editing a role. Data: RoleController::form(). --}}
@php
    use App\Support\RoleCatalog;
    $isAdminRole = $role->name === RoleCatalog::SUPER_ADMIN;
    $protected = $role->exists && RoleCatalog::isProtected($role->name);
    $label = $role->exists ? RoleCatalog::label($role->name) : '';
    $sourceLabel = $source ? RoleCatalog::label($source->name) : '';
@endphp
<x-layout>
    <x-backhead>{{ $role->exists ? __('access_pages.edit_title', ['name' => $label]) : __('access_pages.new_title') }}</x-backhead>
    <div class="container access-page">
        <x-access-tabs active="roles" />

        <form id="role-form" class="user-form" data-warn-unsaved method="POST"
              action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}">
            @csrf
            @if ($role->exists) @method('PUT') @endif

            <div class="uf-main">
                <section class="uf-card">
                    @if ($source)
                        <p class="uf-hint">{{ __('access_pages.copy_of', ['name' => $sourceLabel]) }}</p>
                        @if (RoleCatalog::isProtected($source->name))
                            <div class="alert alert-warning">{{ __('access_pages.copy_warning', ['name' => $sourceLabel]) }}</div>
                        @endif
                    @endif
                    <label for="name" class="form-label fw-semibold">{{ __('access_pages.role_name') }}</label>
                    <input type="text" name="name" id="name" required maxlength="255" @readonly($protected)
                           class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $role->name) }}"
                           @if ($protected) dir="ltr" aria-describedby="name-fixed" @endif>
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    @if ($protected) <div class="form-text" id="name-fixed">{{ __('access_pages.name_fixed') }}</div> @endif

                    <label for="description" class="form-label fw-semibold mt-3">{{ __('access_pages.role_description') }}</label>
                    <textarea name="description" id="description" rows="2" maxlength="1000"
                              placeholder="{{ RoleCatalog::description((string) $role->name) }}"
                              class="form-control @error('description') is-invalid @enderror">{{ old('description', $role->description) }}</textarea>
                    @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </section>

                <section class="uf-card">
                    <h3 class="uf-heading">{{ __('access_pages.what_allowed') }}</h3>
                    @if ($isAdminRole)
                        <p class="mb-0">{{ __('access_pages.admin_all') }}</p>
                    @else
                        <p class="uf-hint">{{ __('access_pages.what_allowed_hint') }}</p>
                        @if ($protected) <p class="uf-hint"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ __('access_pages.by_name_note') }}</p> @endif
                        {{-- Says the switches were on screen, so an empty list means "none". --}}
                        <input type="hidden" name="with_permissions" value="1">
                        <x-permission-picker :groups="$groupedPermissions" :chosen="$chosen" value="id" />
                        @if ($kept->isNotEmpty())
                            <p class="uf-hint mb-0">{{ __('access_pages.kept') }} {{ $kept->map->display_name->implode(__('access_pages.separator')) }}</p>
                        @endif
                    @endif
                </section>
            </div>

            <aside class="uf-side">
                <div class="uf-card uf-summary">
                    <p class="fw-semibold" id="role-affects">{{ trans_choice('access_pages.affects', $role->users->count()) }}</p>
                    @unless ($isAdminRole)
                        <div aria-live="polite">
                            <h3 class="uf-subheading mt-0">{{ __('access_pages.changes') }}</h3>
                            <div id="role-changes"></div>
                        </div>
                    @endunless
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <button type="submit" class="btn btn-primary flex-grow-1">{{ __('messages.Save') }}</button>
                        <a href="{{ route('roles.index') }}" class="btn btn-outline-secondary">{{ __('messages.Cancel') }}</a>
                    </div>
                    @if ($role->users->isNotEmpty())
                        <details class="mt-3">
                            <summary>{{ __('access_pages.who_has_role') }}</summary>
                            @include('roles._people', ['people' => $role->users])
                        </details>
                    @endif
                </div>
            </aside>
        </form>
    </div>

    <script>
    (function () {
        const form = document.getElementById('role-form');
        const target = document.getElementById('role-changes');
        if (!target) return;
        const saved = {{ Js::from($saved) }}.map(String);
        const people = {{ $role->users->count() }};
        const text = {{ Js::from([
            'added' => __('access_pages.added'),
            'removed' => __('access_pages.removed'),
            'none' => __('access_pages.no_changes'),
            'confirm' => trans_choice('access_pages.confirm_affects', $role->users->count()),
        ]) }};
        const boxes = [...form.querySelectorAll('input[name="permissions[]"]')];

        const section = (title, className, items) => {
            if (!items.length) return;
            const heading = document.createElement('span');
            heading.className = className + ' fw-semibold';
            heading.textContent = title;
            const list = document.createElement('ul');
            list.className = 'uf-list';
            items.forEach((box) => {
                const item = document.createElement('li');
                item.textContent = box.closest('.uf-permission').dataset.label;
                list.append(item);
            });
            target.append(heading, list);
        };

        function update() {
            const added = boxes.filter((box) => box.checked && !saved.includes(box.value));
            const removed = boxes.filter((box) => !box.checked && saved.includes(box.value));
            target.replaceChildren();
            section(text.added, 'uf-added', added);
            section(text.removed, 'uf-removed', removed);
            if (!added.length && !removed.length) target.textContent = text.none;

            // Read by the shared confirm-guard when the form is sent.
            if (people && (added.length || removed.length)) form.dataset.confirm = text.confirm;
            else delete form.dataset.confirm;
        }

        form.addEventListener('change', update);
        update();
        window.addEventListener('pageshow', update);
    })();
    </script>
</x-layout>
