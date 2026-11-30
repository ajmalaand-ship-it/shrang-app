<?php

namespace App\Policies;

use App\Models\GenerationJob;
use App\Models\User;

class GenerationJobPolicy
{
    public function view(User $user, GenerationJob $job): bool
    {
        return $user->id === $job->user_id || $user->isAdmin();
    }

    public function retry(User $user, GenerationJob $job): bool
    {
        return $user->id === $job->user_id && $job->status === 'failed';
    }
}
