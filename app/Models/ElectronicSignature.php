<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'user_id', 'batch_id', 'signature_type', 'name', 'purpose',
    'ip_address', 'signed_at', 'signable_type', 'signable_id',
])]
class ElectronicSignature extends Model
{
    public const TYPE_EXECUTION = 'execution';

    public const TYPE_QC = 'qc';

    public const TYPE_APPROVAL = 'approval';

    public const TYPE_REJECTION = 'rejection';

    public const TYPE_DEVIATION_CLOSURE = 'deviation_closure';

    public const TYPE_BATCH_CLOSURE = 'batch_closure';

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function signable(): MorphTo
    {
        return $this->morphTo();
    }
}
