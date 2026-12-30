{{-- One permission in the guide. holder_* are set by PermissionController::index(). --}}
@php use App\Models\Permission; use App\Services\AccessRules; use App\Support\RoleCatalog; @endphp
<details class="guide-item" data-search="{{ mb_strtolower("{$permission->display_name} {$permission->name} {$permission->description}") }}">
    <summary>
        <span class="guide-name">
            <span class="fw-semibold">{{ $permission->display_name }}</span>
            @if (in_array($permission->name, AccessRules::usesPermissions('helpline') ? Permission::NOT_OFFERED : Permission::NO_EFFECT, true))
                <span class="access-badge">{{ __('access_pages.no_effect') }}</span>
            @elseif (in_array($permission->name, AccessRules::notInEffectYet(), true))
                <span class="access-badge">{{ __('access_pages.not_in_effect_yet') }}</span>
            @elseif (in_array($permission->name, Permission::HELPLINE_API_ONLY, true))
                <span class="access-badge">{{ __('access_pages.helpline_api_only') }}</span>
            @endif
            <span class="uf-role-text">{{ $permission->description }}</span>
        </span>
        <span class="uf-count">{{ trans_choice('access_pages.has_it', $permission->holder_count) }}</span>
    </summary>
    <div class="guide-holders">
        <code class="uf-key" dir="ltr">{{ $permission->name }}</code>
        @if ($permission->holder_roles->isNotEmpty())
            <h4 class="uf-subheading">{{ __('access_pages.through_role') }}</h4>
            <ul class="uf-list">
                @foreach ($permission->holder_roles as $role)
                    <li><a href="{{ route('roles.edit', $role) }}">{{ RoleCatalog::label($role->name) }}</a> ({{ trans_choice('access_pages.has_it', $role->users->count()) }})</li>
                @endforeach
            </ul>
        @endif
        @if ($permission->users->isNotEmpty())
            <h4 class="uf-subheading">{{ __('access_pages.given_directly') }}</h4>
            @include('roles._people', ['people' => $permission->users])
        @endif
        @if ($permission->holder_roles->isEmpty() && $permission->users->isEmpty())
            <p class="uf-hint mb-0">{{ __('access_pages.nobody') }}</p>
        @endif
    </div>
</details>
