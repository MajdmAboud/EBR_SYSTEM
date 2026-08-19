<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'batch_id', 'workflow_step_id', 'executed_by', 'started_at', 'completed_at',
    'input_quantity', 'output_quantity', 'duration_minutes', 'temperature', 'equipment_id',
    'actual_value', 'validation_status', 'input_notes', 'output_notes', 'remarks',
])]
class BatchStepExecution extends Model
{
    public const VALIDATION_WITHIN = 'within';

    public const VALIDATION_OOS = 'oos';

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'input_quantity' => 'decimal:3',
            'output_quantity' => 'decimal:3',
            'temperature' => 'decimal:2',
            'actual_value' => 'decimal:3',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function workflowStep(): BelongsTo
    {
        return $this->belongsTo(WorkflowStep::class);
    }

    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }
}
