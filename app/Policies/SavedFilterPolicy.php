<?php

namespace App\Policies;

use App\Models\SavedFilter;
use App\Models\User;

class SavedFilterPolicy
{
    public function delete(User $user, SavedFilter $filter): bool
    {
        return $filter->user_id === $user->id;
    }
}
