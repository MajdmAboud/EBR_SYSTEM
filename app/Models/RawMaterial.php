<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'supplier', 'lot_number', 'quantity', 'unit', 'expiry_date', 'is_active'])]
class RawMaterial extends Model
{
    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Batch material usages referencing this raw material.
     */
    public function batchMaterials(): HasMany
    {
        return $this->hasMany(BatchMaterial::class);
    }
}
