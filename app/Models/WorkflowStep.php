<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'batch_id', 'step_number', 'name', 'instructions', 'acceptance_min', 'acceptance_max',
    'ipc_requirements', 'status', 'performed_by', 'performed_at', 'remarks',
])]
class WorkflowStep extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    protected function casts(): array
    {
        return [
            'acceptance_min' => 'decimal:3',
            'acceptance_max' => 'decimal:3',
            'ipc_requirements' => 'array',
            'performed_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function executions(): HasMany
    {
        return $this->hasMany(BatchStepExecution::class);
    }

    public function ipcControls(): HasMany
    {
        return $this->hasMany(IpcControl::class);
    }

    /**
     * Required In-Process Controls (IPC) for a step of the default batch
     * template. Mirrors LineClearance::defaultChecklist(): an academic, concise
     * set of numeric in-process checks per step. Steps without controls return
     * an empty list.
     */
    public static function defaultIpcRequirements(int $stepNumber): array
    {
        return match ($stepNumber) {
            1 => [
                ['parameter' => 'درجة حرارة الخلط', 'target' => 25, 'min_value' => 20, 'max_value' => 30],
                ['parameter' => 'زمن الخلط (دقيقة)', 'target' => 20, 'min_value' => 15, 'max_value' => 25],
            ],
            2 => [
                ['parameter' => 'ضغط التشكيل (kN)', 'target' => 5, 'min_value' => 4, 'max_value' => 6],
            ],
            3 => [
                ['parameter' => 'رطوبة الغرفة (%)', 'target' => 40, 'min_value' => 30, 'max_value' => 50],
            ],
            default => [],
        };
    }
}
