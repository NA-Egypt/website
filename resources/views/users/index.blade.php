@php
    $userUrl = fn (string $route) => route($route, ['user' => '__ID__']);
    $props = [
        'fetchUrl' => route('users.index'),
        'createUrl' => route('users.create'),
        'urls' => [
            'edit' => $userUrl('users.edit'),
            'delete' => $userUrl('users.destroy'),
            'deleteCheck' => $userUrl('users.delete_check'),
            'deactivate' => $userUrl('users.deactivate'),
            'reactivate' => $userUrl('users.reactivate'),
            'signInAs' => $userUrl('users.impersonate'),
        ],
        'currentUserId' => auth()->id(),
        'roles' => $roles,
        'serviceBodies' => $serviceBodies,
        'initialCounts' => $kpiStats,
        'text' => trans('users_list') + [
            'signInAs' => __('messages.impersonate_user'),
            'confirmSignInAs' => __('messages.confirm_impersonate'),
            'deactivate' => __('access.deactivate'),
            'reactivate' => __('access.reactivate'),
            'confirmDeactivate' => __('access.confirm_deactivate'),
            'confirmDeactivateDetails' => __('access.confirm_deactivate_details'),
            'confirmReactivate' => __('access.confirm_reactivate'),
            'confirmDelete' => __('messages.Confirm Delete User'),
            'deleted' => __('messages.user_deleted_success'),
            'actionFailed' => __('access.action_failed'),
        ],
    ];
@endphp
<x-layout>
    <x-backhead>{{ __('access_pages.area') }}</x-backhead>
    <div class="container access-page">
        <x-access-tabs active="users" />
        <div data-vue-app="UsersDataTable" data-props="{{ json_encode($props) }}"></div>
    </div>
</x-layout>
