<x-layout>
    <x-backhead>{{ __('messages.Edit User') }}: {{ $user->display_name ?: $user->name }}</x-backhead>
    @include('users._form')
</x-layout>
