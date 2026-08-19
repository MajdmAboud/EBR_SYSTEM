<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'batch_id', 'input_quantity', 'output_quantity', 'waste_quantity',
    'expected_output', 'allowed_tolerance', 'actual_output', 'difference',
    'difference_pct', 'result', 'created_by',
])]
class BatchReconciliation extends Model
{
    public const RESULT_ACCEPTABLE = 'acceptable';

    public const RESULT_FLAGGED = 'flagged';

    protected function casts(): array
    {
        return [
            'input_quantity' => 'decimal:3',
            'output_quantity' => 'decimal:3',
            'waste_quantity' => 'decimal:3',
            'expected_output' => 'decimal:3',
            'allowed_tolerance' => 'decimal:2',
            'actual_output' => 'decimal:3',
            'difference' => 'decimal:3',
            'difference_pct' => 'decimal:2',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
