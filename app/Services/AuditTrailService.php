<?php

namespace App\Services;

use App\Models\AuditTrail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AuditTrailService
{
    /**
     * Record an audit trail entry inside the current transaction.
     */
    public function record(
        Model $entity,
        string $action,
        ?string $description = null,
        array $oldValues = [],
        array $newValues = [],
    ): AuditTrail {
        try {
            return AuditTrail::create([
                'entity_type' => $entity->getMorphClass(),
                'entity_id' => $entity->getKey(),
                'user_id' => Auth::id(),
                'action' => $action,
                'description' => $description,
                'old_values' => $oldValues ?: null,
                'new_values' => $newValues ?: null,
                'ip_address' => request()->ip(),
            ]);
        } catch (\Throwable $e) {
            Log::error('audit_trail.record_failed', ['entity' => $entity->getMorphClass(), 'action' => $action, 'error' => $e->getMessage()]);

            throw $e;
        }
    }
}
