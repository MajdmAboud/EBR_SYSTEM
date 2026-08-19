<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'batch_id', 'workflow_step_id', 'parameter', 'target', 'min_value', 'max_value',
    'actual_value', 'result', 'performed_by', 'performed_at', 'remarks',
])]
class IpcControl extends Model
{
    public const RESULT_PASS = 'pass';

    public const RESULT_FAIL = 'fail';

    protected function casts(): array
    {
        return [
            'target' => 'decimal:3',
            'min_value' => 'decimal:3',
            'max_value' => 'decimal:3',
            'actual_value' => 'decimal:3',
            'performed_at' => 'datetime',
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

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
