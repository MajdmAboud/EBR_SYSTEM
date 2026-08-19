<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code', 'name', 'type', 'location', 'calibration_date', 'calibration_due_date',
    'qualification_status', 'is_active',
])]
class Equipment extends Model
{
    public const QUALIFIED = 'qualified';

    public const NOT_QUALIFIED = 'not_qualified';

    protected function casts(): array
    {
        return [
            'calibration_date' => 'date',
            'calibration_due_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Calibration is valid when no due date is set (no calibration data → check skipped)
     * or the due date has not passed yet.
     */
    public function isCalibrationValid(): bool
    {
        return $this->calibration_due_date === null
            || $this->calibration_due_date->isFuture();
    }

    /**
     * Batch equipment usages referencing this equipment.
     */
    public function batchEquipment(): HasMany
    {
        return $this->hasMany(BatchEquipment::class);
    }
}
