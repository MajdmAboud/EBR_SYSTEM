<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'batch_id', 'workflow_step_id', 'test_name', 'specification', 'method',
    'result_value', 'unit', 'status', 'tested_by', 'tested_at', 'remarks',
    'reviewed_by', 'reviewed_at',
])]
class QcResult extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PASS = 'pass';

    public const STATUS_FAIL = 'fail';

    protected function casts(): array
    {
        return [
            'tested_at' => 'datetime',
            'reviewed_at' => 'datetime',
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

    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
