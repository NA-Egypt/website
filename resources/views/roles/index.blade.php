@php use App\Support\RoleCatalog; @endphp
<x-layout>
    <x-backhead>{{ __('access_pages.area') }}</x-backhead>
    <div class="container access-page">
        <x-access-tabs active="roles" />

        <div class="access-intro">
            <p class="uf-hint mb-0">{{ __('access_pages.roles_intro') }}</p>
            <a href="{{ route('roles.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('access_pages.new_role') }}</a>
        </div>

        <div class="access-roles">
            @foreach ($roles as $role)
                @php
                    $label = RoleCatalog::label($role->name);
                    $protected = RoleCatalog::isProtected($role->name);
                @endphp
                <article class="uf-card access-role">
                    <h3 class="uf-heading">{{ $label }}</h3>
                    <p class="mb-2">
                        <code class="uf-key" dir="ltr">{{ $role->name }}</code>
                        @if ($protected) <span class="access-badge">{{ __('access_pages.built_in') }}</span> @endif
                    </p>
                    <p class="uf-role-text">{{ RoleCatalog::describe($role) }}</p>

                    @if ($role->users->isEmpty())
                        <p class="text-muted mb-1">{{ trans_choice('access_pages.people', 0) }}</p>
                    @else
                        <details>
                            <summary>{{ trans_choice('access_pages.people', $role->users->count()) }}</summary>
                            @include('roles._people', ['people' => $role->users])
                        </details>
                    @endif
                    <p class="text-muted mb-3">
                        {{ $role->name === RoleCatalog::SUPER_ADMIN ? __('access_pages.everything') : trans_choice('access_pages.permissions', $role->offered_count) }}
                    </p>

                    <div class="access-actions">
                        <a href="{{ route('roles.edit', $role) }}" class="btn btn-outline-primary" aria-label="{{ __('access_pages.edit_named', ['name' => $label]) }}">{{ __('access_pages.edit') }}</a>
                        @if ($role->name !== RoleCatalog::SUPER_ADMIN)
                            <a href="{{ route('roles.create', ['from' => $role->id]) }}" class="btn btn-outline-secondary" aria-label="{{ __('access_pages.duplicate_named', ['name' => $label]) }}">{{ __('access_pages.duplicate') }}</a>
                        @endif
                        @if (! $protected && $role->users->isEmpty())
                            <form method="POST" action="{{ route('roles.destroy', $role) }}" data-confirm="{{ __('access_pages.confirm_delete', ['name' => $label]) }}">
                                @csrf @method('DELETE')
                                <button class="btn btn-outline-danger" aria-label="{{ __('access_pages.delete_named', ['name' => $label]) }}">{{ __('messages.Delete') }}</button>
                            </form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</x-layout>
