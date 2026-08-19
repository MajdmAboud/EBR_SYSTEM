<?php

namespace App\Services;

use App\Models\Product;

class BatchSnapshotService
{
    /**
     * Build an immutable snapshot of the batch configuration at creation time.
     * Historical batches stay reconstructable even if master data changes later.
     */
    public function for(Product $product, array $stepNames): array
    {
        return [
            'product_code' => $product->code,
            'product_name' => $product->name,
            'product_strength' => $product->strength,
            'product_unit' => $product->unit,
            'qc_requirements' => $product->qc_requirements ?? [],
            'steps' => array_values(array_map(
                fn (string $name, int $i) => ['name' => $name, 'step_number' => $i + 1],
                $stepNames,
                array_keys($stepNames)
            )),
            'captured_at' => now()->toDateTimeString(),
        ];
    }
}
