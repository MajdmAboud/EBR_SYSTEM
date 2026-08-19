<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'dosage_form', 'strength', 'unit', 'description', 'qc_requirements', 'is_active'])]
class Product extends Model
{
    protected function casts(): array
    {
        return [
            'qc_requirements' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Batches manufactured for this product.
     */
    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }
}
