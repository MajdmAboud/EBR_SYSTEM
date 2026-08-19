<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'batch_number', 'product_id', 'status', 'planned_quantity', 'unit',
    'manufacture_date', 'expiry_date', 'created_by', 'notes', 'snapshot',
])]
class Batch extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_QC = 'qc';

    public const STATUS_QA_REVIEW = 'qa_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_ON_HOLD = 'on_hold';

    public const STATUS_CLOSED = 'closed';

    protected function casts(): array
    {
        return [
            'manufacture_date' => 'date',
            'expiry_date' => 'date',
            'snapshot' => 'array',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(BatchMaterial::class);
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(BatchEquipment::class);
    }

    public function workflowSteps(): HasMany
    {
        return $this->hasMany(WorkflowStep::class)->orderBy('step_number');
    }

    public function stepExecutions(): HasMany
    {
        return $this->hasMany(BatchStepExecution::class);
    }

    public function lineClearance(): HasOne
    {
        return $this->hasOne(LineClearance::class);
    }

    public function ipcControls(): HasMany
    {
        return $this->hasMany(IpcControl::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(BatchReview::class)->latestOfMany();
    }

    public function reconciliation(): HasOne
    {
        return $this->hasOne(BatchReconciliation::class)->latestOfMany();
    }

    public function qcResults(): HasMany
    {
        return $this->hasMany(QcResult::class);
    }

    public function deviations(): HasMany
    {
        return $this->hasMany(Deviation::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(ElectronicSignature::class);
    }
}
