<?php

namespace App\Policies;

use App\Models\Generation;
use App\Models\User;

/**
 * A generation belongs to the user who created it; nobody else can see or act on it.
 * Denied requests answer 404 (not 403), so ids of other users' generations reveal nothing.
 */
class GenerationPolicy
{
    public function view(User $user, Generation $generation): bool
    {
        return $generation->user_id === $user->id;
    }
}
