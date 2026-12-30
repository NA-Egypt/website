{{-- The three pages about who can do what. $active: users, roles or guide. --}}
@props(['active'])
<nav class="access-tabs" aria-label="{{ __('access_pages.area') }}">
    @foreach (['users' => 'users.index', 'roles' => 'roles.index', 'guide' => 'permissions.index'] as $tab => $route)
        <a href="{{ route($route) }}" @if ($active === $tab) aria-current="page" @endif>{{ __("access_pages.{$tab}") }}</a>
    @endforeach
</nav>
