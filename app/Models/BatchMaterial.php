<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'batch_id', 'raw_material_id', 'theoretical_quantity', 'tolerance', 'verification_status',
    'verified_by', 'verified_at', 'required_quantity', 'actual_quantity', 'difference',
    'difference_pct', 'dispensed_by', 'dispensed_at', 'quantity_used', 'unit', 'lot_number',
])]
class BatchMaterial extends Model
{
    public const VERIFICATION_PENDING = 'pending';

    public const VERIFICATION_VERIFIED = 'verified';

    public const VERIFICATION_REJECTED = 'rejected';

    protected function casts(): array
    {
        return [
            'theoretical_quantity' => 'decimal:3',
            'tolerance' => 'decimal:2',
            'verified_at' => 'datetime',
            'required_quantity' => 'decimal:3',
            'actual_quantity' => 'decimal:3',
            'difference' => 'decimal:3',
            'difference_pct' => 'decimal:2',
            'dispensed_at' => 'datetime',
            'quantity_used' => 'decimal:3',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function rawMaterial(): BelongsTo
    {
        return $this->belongsTo(RawMaterial::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function dispenser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispensed_by');
    }
}
