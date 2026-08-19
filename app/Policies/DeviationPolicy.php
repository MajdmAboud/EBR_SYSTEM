<?php

namespace App\Policies;

use App\Models\Deviation;
use App\Models\User;

/**
 * Deviation review and closure are QA-only operational steps. The Administrator
 * role manages users, roles and system configuration — it does not act as
 * operational QC/QA and therefore must never perform these operations just
 * because it holds the manage permission.
 */
class DeviationPolicy
{
    public function review(User $user, Deviation $deviation): bool
    {
        return $user->hasRole('qa') && $user->hasPermission('deviations.manage');
    }

    public function close(User $user, Deviation $deviation): bool
    {
        return $user->hasRole('qa') && $user->hasPermission('deviations.manage');
    }
}
