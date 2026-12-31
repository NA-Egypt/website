<?php

namespace App\Policies;

use App\Models\Meeting;
use App\Models\User;
use App\Services\AccessRules;

class MeetingPolicy
{
    public function viewAny(User $user): bool
    {
        return AccessRules::allows($user, 'see all groups and meetings');
    }

    public function create(User $user): bool
    {
        return AccessRules::allows($user, 'manage own group');
    }

    public function update(User $user, Meeting $meeting): bool
    {
        return AccessRules::allows($user, 'manage own group') && $meeting->group && $meeting->group->user_id === $user->id;
    }

    public function delete(User $user, Meeting $meeting): bool
    {
        return $this->update($user, $meeting);
    }
}
