<?php

namespace App\Policies;

use App\Models\Batch;
use App\Models\User;

/**
 * Batch review / approval / rejection are QA-only operational steps. The
 * Administrator role manages users, roles and system configuration — it does
 * not act as operational QA and therefore must never approve or reject a batch
 * review even though it holds the batches.review permission.
 */
class BatchReviewPolicy
{
    public function review(User $user, Batch $batch): bool
    {
        return $user->hasRole('qa') && $user->hasPermission('batches.review');
    }

    public function approve(User $user, Batch $batch): bool
    {
        return $this->review($user, $batch);
    }

    public function reject(User $user, Batch $batch): bool
    {
        return $this->review($user, $batch);
    }
}
