<?php

namespace App\Policies;

use App\Models\Team;
use App\Models\User;

class TeamPolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Team $team): bool
    {
        return $team->user_id !== null && $team->user_id === $user->id;
    }

    /**
     * Taking ownership is an administrator's job, not an owner's. Editing
     * still runs through update(), so an administrator who needs to change a
     * team claims it first and the reassignment is left on the record.
     */
    public function claim(User $user, Team $team): bool
    {
        return $user->is_admin && $team->user_id !== $user->id;
    }

    public function delete(User $user, Team $team): bool
    {
        return $this->update($user, $team);
    }
}
