{{--
    One form for adding and editing a user: person, role, where, extra
    permissions, and a running summary beside Save. Data comes from
    UserController::formData(). It still works as plain switches without
    JavaScript; the server applies the same rules.
--}}
@php
    use App\Support\RoleCatalog;
    $ar = app()->getLocale() === 'ar';
    $nameOf = fn ($item) => $item ? ($ar ? ($item->ar_name ?: $item->en_name) : ($item->en_name ?: $item->ar_name)) : null;
    // The stored value: for a GSR the model answers with the group's service body instead.
    $serviceBodyId = old('service_body_id', $user->exists ? $user->getRawOriginal('service_body_id') : null);
    $rolesForScript = $roles->mapWithKeys(fn ($role) => [$role->name => [
        'label' => RoleCatalog::label($role->name),
        'description' => RoleCatalog::description($role->name) ?: (string) $role->description,
        'permissions' => $role->permissions->pluck('name'),
    ]]);
    $canImpersonate = $user->exists && auth()->user()->hasRole('super admin') && ! $user->hasRole('super admin') && ! $user->isDeactivated();
@endphp

<div class="container user-form-page">
    @if ($user->exists && $user->isDeactivated())
        <div class="alert alert-warning fw-semibold">{{ __('user_form.deactivated_note') }}</div>
    @endif

    <form id="user-form" class="user-form" data-warn-unsaved method="POST"
          action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
        @csrf
        @if ($user->exists) @method('PUT') @endif

        <div class="uf-main">
            <section class="uf-card">
                <h3 class="uf-heading">{{ __('user_form.person') }}</h3>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="display_name" class="form-label fw-semibold">{{ __('messages.Display Name') }}</label>
                        <input type="text" name="display_name" id="display_name" required maxlength="255"
                               class="form-control @error('display_name') is-invalid @enderror"
                               value="{{ old('display_name', $user->display_name) }}">
                        @error('display_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label for="email" class="form-label fw-semibold">{{ __('messages.Email') }}</label>
                        <input type="email" name="email" id="email" required maxlength="255" dir="ltr" aria-describedby="email_hint"
                               class="form-control @error('email') is-invalid @enderror"
                               value="{{ old('email', $user->email) }}">
                        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="form-text" id="email_hint">{{ __('user_form.email_hint') }}</div>
                    </div>
                </div>
            </section>

            <section class="uf-card">
                <h3 class="uf-heading" id="uf-role">{{ __('user_form.role') }}</h3>
                <p class="uf-hint">{{ __('user_form.role_hint') }}</p>
                <div class="uf-roles" role="group" aria-labelledby="uf-role">
                    @foreach ($roles as $role)
                        <label class="uf-role">
                            <input type="checkbox" name="roles[]" value="{{ $role->name }}" class="form-check-input"
                                   @checked(in_array($role->name, $chosenRoles) || in_array((string) $role->id, $chosenRoles, true))>
                            <span>
                                <span class="uf-role-name">{{ RoleCatalog::label($role->name) }}</span>
                                <span class="uf-role-text">{{ RoleCatalog::description($role->name) ?: $role->description }}</span>
                                <code class="uf-key" dir="ltr">{{ $role->name }}</code>
                            </span>
                        </label>
                    @endforeach
                </div>
            </section>

            <section class="uf-card" id="uf-where">
                <h3 class="uf-heading">{{ __('user_form.where') }}</h3>
                <p class="uf-hint" id="uf-where-hint">{{ __('user_form.where_hint') }}</p>
                <label for="service_body_id" class="form-label fw-semibold">{{ __('user_form.service_body') }}</label>
                <select name="service_body_id" id="service_body_id" aria-describedby="uf-where-hint"
                        class="form-select @error('service_body_id') is-invalid @enderror">
                    <option value="">{{ __('user_form.choose') }}</option>
                    @foreach ($serviceBodies as $body)
                        <option value="{{ $body->id }}" @selected((string) $serviceBodyId === (string) $body->id)>{{ $nameOf($body) }}</option>
                    @endforeach
                </select>
                @error('service_body_id') <div class="invalid-feedback">{{ $message }}</div> @enderror

                <div id="uf-position" hidden>
                    <h4 class="uf-subheading" id="uf-position-title">{{ __('user_form.position') }}</h4>
                    <div class="uf-positions" role="group" aria-labelledby="uf-position-title" aria-describedby="uf-position-hint">
                        @foreach ([
                            'writer' => ['create sb agenda', 'edit sb agenda'],
                            'facilitator' => ['delete sb agenda'],
                            'none' => [],
                        ] as $position => $grants)
                            <button type="button" class="uf-position" aria-pressed="false" data-grants="{{ json_encode($grants) }}">
                                <strong>{{ __("user_form.position_{$position}") }}</strong>
                                <span>{{ __("user_form.position_{$position}_hint") }}</span>
                            </button>
                        @endforeach
                    </div>
                    <p class="uf-hint mb-0" id="uf-position-hint">{{ __('user_form.position_hint') }}</p>
                </div>
            </section>

            <section class="uf-card" id="uf-group" hidden>
                @if ($group)
                    {{ __('user_form.group_linked') }}
                    <a href="{{ route('group.show', $group) }}" class="fw-bold">{{ $nameOf($group) }}</a>
                @else
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    {{ $user->exists ? __('user_form.group_missing') : __('user_form.group_new') }}
                @endif
            </section>

            <details class="uf-card" id="uf-extra" @if ($errors->has('permissions.*')) open @endif>
                <summary>
                    <span class="uf-heading">{{ __('user_form.extra') }}</span>
                    <span class="uf-count" id="uf-extra-count"></span>
                </summary>
                <p class="uf-hint mt-2">{{ __('user_form.extra_hint') }}</p>
                @if ($errors->has('permissions.*')) <div class="text-danger mb-2">{{ $errors->first('permissions.*') }}</div> @endif
                <input type="search" id="userPermissionSearch" class="form-control mb-3"
                       placeholder="{{ __('messages.Search permissions...') }}" aria-label="{{ __('messages.Search permissions...') }}">

                @foreach ($groupedPermissions as $category)
                    @continue($category['permissions']->isEmpty())
                    <fieldset class="uf-category">
                        <legend><i class="bi {{ $category['icon'] }}" aria-hidden="true"></i> {{ $category['title'] }}</legend>
                        @foreach ($category['permissions'] as $permission)
                            <label class="uf-permission user-perm-item" data-label="{{ $permission->display_name }}"
                                   data-search="{{ mb_strtolower("{$permission->display_name} {$permission->name} {$permission->description}") }}">
                                <input type="checkbox" name="permissions[]" value="{{ $permission->name }}" class="form-check-input"
                                       @checked(in_array($permission->name, $chosenPermissions, true))>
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
                <p id="noSearchMatches" class="text-center text-muted py-3 mb-0" hidden>{{ __('messages.No permissions match your search') }}</p>

                @if ($keptPermissions->isNotEmpty())
                    <p class="uf-hint mb-0">
                        {{ __('user_form.kept') }}
                        {{ $keptPermissions->map->display_name->implode($ar ? '، ' : ', ') }}
                    </p>
                @endif
            </details>
        </div>

        <aside class="uf-side">
            <div class="uf-card uf-summary">
                <div aria-live="polite">
                    <h3 class="uf-heading">{{ __('user_form.summary') }}</h3>
                    <div id="uf-can"></div>
                    <h4 class="uf-subheading">{{ __('user_form.changes') }}</h4>
                    <div id="uf-changes"></div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <button type="submit" class="btn btn-primary flex-grow-1">{{ __('messages.Save') }}</button>
                    <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">{{ __('messages.Cancel') }}</a>
                </div>
                @if ($canImpersonate)
                    <button type="submit" form="impersonate-form" class="btn btn-link w-100 mt-2"
                            data-confirm="{{ __('messages.confirm_impersonate') }}" data-confirm-tone="info">{{ __('messages.impersonate_user') }}</button>
                @endif
            </div>
        </aside>
    </form>

    @if ($canImpersonate)
        <form id="impersonate-form" action="{{ route('users.impersonate', $user) }}" method="POST" hidden>@csrf</form>
    @endif
</div>

<script>
(function () {
    const form = document.getElementById('user-form');
    const roles = {{ Js::from($rolesForScript) }};
    const savedRoles = {{ Js::from($savedRoles) }};
    const savedPermissions = {{ Js::from($savedPermissions) }};
    const needsServiceBody = {{ Js::from(RoleCatalog::NEEDS_SERVICE_BODY) }};
    const text = {{ Js::from(trans('user_form')) }};
    const ADMIN = {{ Js::from(RoleCatalog::SUPER_ADMIN) }};
    const AGENDA = ['create sb agenda', 'edit sb agenda', 'delete sb agenda'];

    const $ = (id) => document.getElementById(id);
    const roleBoxes = [...form.querySelectorAll('input[name="roles[]"]')];
    const permissionBoxes = [...form.querySelectorAll('input[name="permissions[]"]')];
    const serviceBody = $('service_body_id');
    const savedServiceBody = {{ Js::from((string) ($user->exists ? $user->getRawOriginal('service_body_id') : '')) }};
    const row = (box) => box.closest('.uf-permission');
    const labelOf = (box) => row(box).dataset.label;
    const checked = (boxes) => boxes.filter((box) => box.checked).map((box) => box.value);

    const element = (tag, className, content) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        node.textContent = content;
        return node;
    };
    const list = (items, className) => {
        const node = document.createElement('ul');
        node.className = 'uf-list ' + (className || '');
        items.forEach((item) => node.append(element('li', '', item)));
        return node;
    };

    function update() {
        const chosen = checked(roleBoxes);
        const isAdmin = chosen.includes(ADMIN);
        // The first chosen role that already grants a permission, or nothing.
        const grantedBy = (name) => (isAdmin ? ADMIN : chosen.find((role) => roles[role].permissions.includes(name)));

        // Where: only for roles that work inside a service body, or when one is already set.
        const needsBody = chosen.some((role) => needsServiceBody.includes(role));
        $('uf-where').hidden = !needsBody && (!serviceBody.value || chosen.includes('gsr')) && !serviceBody.classList.contains('is-invalid');
        serviceBody.required = needsBody;
        $('uf-group').hidden = !chosen.includes('gsr');

        // Extra permissions: what the role includes is shown as on and locked. The
        // box underneath keeps its own state, so the person's extras are not lost.
        permissionBoxes.forEach((box) => {
            const role = grantedBy(box.value);
            const item = row(box);
            item.classList.toggle('is-included', Boolean(role));
            box.hidden = Boolean(role);
            item.querySelector('.uf-lock').hidden = !role;
            const note = item.querySelector('.uf-included');
            note.hidden = !role;
            note.textContent = role ? text.included.replace(':role', roles[role].label) : '';
        });
        const extras = permissionBoxes.filter((box) => box.checked && !grantedBy(box.value));
        $('uf-extra-count').textContent = extras.length ? text.extra_count.replace(':count', extras.length) : '';

        // Position: pressed when the agenda permissions match exactly.
        $('uf-position').hidden = !chosen.includes('ServiceBody') || AGENDA.every((name) => grantedBy(name));
        const agenda = checked(permissionBoxes).filter((name) => AGENDA.includes(name)).sort().join();
        form.querySelectorAll('.uf-position').forEach((button) => {
            button.setAttribute('aria-pressed', String(JSON.parse(button.dataset.grants).sort().join() === agenda));
        });

        // Summary
        const can = $('uf-can');
        can.replaceChildren();
        if (isAdmin) can.append(element('p', 'mb-0', text.summary_all));
        else if (!chosen.length && !extras.length) can.append(element('p', 'text-muted mb-0', text.summary_none));
        else {
            chosen.forEach((role) => {
                can.append(element('strong', 'd-block', roles[role].label));
                if (roles[role].description) can.append(element('p', 'uf-role-text mb-2', roles[role].description));
            });
            if (extras.length) can.append(element('span', 'fw-semibold', text.summary_extra), list(extras.map(labelOf)));
        }

        const now = checked(permissionBoxes);
        const offered = permissionBoxes.map((box) => box.value);
        const nameOfPermission = (name) => labelOf(permissionBoxes.find((box) => box.value === name));
        const added = chosen.filter((role) => !savedRoles.includes(role)).map((role) => roles[role].label)
            .concat(now.filter((name) => !savedPermissions.includes(name)).map(nameOfPermission));
        const removed = savedRoles.filter((role) => !chosen.includes(role)).map((role) => roles[role].label)
            .concat(savedPermissions.filter((name) => offered.includes(name) && !now.includes(name)).map(nameOfPermission));
        const nameOfBody = (id) => [...serviceBody.options].find((option) => id && option.value === id)?.text;
        if (serviceBody.value !== savedServiceBody) {
            if (nameOfBody(serviceBody.value)) added.push(nameOfBody(serviceBody.value));
            if (nameOfBody(savedServiceBody)) removed.push(nameOfBody(savedServiceBody));
        }
        const changes = $('uf-changes');
        changes.replaceChildren();
        if (added.length) changes.append(element('span', 'uf-added fw-semibold', text.added), list(added));
        if (removed.length) changes.append(element('span', 'uf-removed fw-semibold', text.removed), list(removed));
        if (!added.length && !removed.length) changes.append(element('p', 'text-muted mb-0', text.no_changes));

        // Read by the shared confirm-guard when the form is sent.
        const wasAdmin = savedRoles.includes(ADMIN);
        if (isAdmin !== wasAdmin) form.dataset.confirm = isAdmin ? text.confirm_grant_admin : text.confirm_revoke_admin;
        else delete form.dataset.confirm;
    }

    form.addEventListener('change', update);
    form.querySelectorAll('.uf-position').forEach((button) => button.addEventListener('click', () => {
        const grants = JSON.parse(button.dataset.grants);
        permissionBoxes.filter((box) => AGENDA.includes(box.value)).forEach((box) => { box.checked = grants.includes(box.value); });
        update();
    }));

    const search = $('userPermissionSearch');
    search.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
    search.addEventListener('input', () => {
        const query = search.value.trim().toLowerCase();
        permissionBoxes.forEach((box) => { row(box).hidden = !row(box).dataset.search.includes(query); });
        form.querySelectorAll('.uf-category').forEach((category) => {
            category.hidden = !category.querySelector('.uf-permission:not([hidden])');
        });
        $('noSearchMatches').hidden = Boolean(form.querySelector('.uf-permission:not([hidden])'));
    });

    update();
    // The browser may restore earlier choices after "Back".
    window.addEventListener('pageshow', update);
})();
</script>
