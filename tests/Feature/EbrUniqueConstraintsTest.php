<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Models\BatchMaterial;
use App\Models\BatchReconciliation;
use App\Models\BatchReview;
use App\Models\Equipment;
use App\Models\LineClearance;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\WorkflowStep;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * P10 — Database Uniqueness Hardening (2026-08-15).
 *
 * Four domain invariants are enforced by the database:
 *   batch_materials(batch_id, raw_material_id)  one material row per batch
 *   batch_equipment(batch_id, equipment_id)     one equipment row per batch
 *   workflow_steps(batch_id, step_number)       one template step per number
 *   line_clearances(batch_id)                    1:1 with the batch
 *
 * batch_reviews and batch_reconciliations deliberately keep NO unique
 * constraint: multiple historical rows are legitimate (re-review / re-record,
 * latestOfMany() is authoritative) — proven by the last two tests.
 */
class EbrUniqueConstraintsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_unique_indexes_exist_for_all_four_constraints(): void
    {
        $this->assertTrue(Schema::hasIndex('batch_materials', 'batch_materials_batch_material_unique'));
        $this->assertTrue(Schema::hasIndex('batch_equipment', 'batch_equipment_batch_equipment_unique'));
        $this->assertTrue(Schema::hasIndex('workflow_steps', 'workflow_steps_batch_step_unique'));
        $this->assertTrue(Schema::hasIndex('line_clearances', 'line_clearances_batch_unique'));
    }

    public function test_duplicate_batch_material_rejected_by_database(): void
    {
        $batch = $this->batch();
        $material = RawMaterial::first();

        BatchMaterial::create([
            'batch_id' => $batch->id,
            'raw_material_id' => $material->id,
            'theoretical_quantity' => 100,
            'tolerance' => 2,
            'unit' => 'kg',
            'lot_number' => $material->lot_number,
            'verification_status' => BatchMaterial::VERIFICATION_PENDING,
        ]);

        $this->assertDuplicateRejected(fn () => BatchMaterial::create([
            'batch_id' => $batch->id,
            'raw_material_id' => $material->id,
            'theoretical_quantity' => 100,
            'tolerance' => 2,
            'unit' => 'kg',
            'lot_number' => $material->lot_number,
            'verification_status' => BatchMaterial::VERIFICATION_PENDING,
        ]));

        $this->assertSame(1, $batch->materials()->count());
    }

    public function test_duplicate_batch_equipment_rejected_by_database(): void
    {
        $batch = $this->batch();

        BatchEquipment::create([
            'batch_id' => $batch->id,
            'equipment_id' => Equipment::first()->id,
            'usage_date' => now()->toDateString(),
            'verification_status' => BatchEquipment::VERIFICATION_PENDING,
        ]);

        $this->assertDuplicateRejected(fn () => BatchEquipment::create([
            'batch_id' => $batch->id,
            'equipment_id' => Equipment::first()->id,
            'usage_date' => now()->toDateString(),
            'verification_status' => BatchEquipment::VERIFICATION_PENDING,
        ]));

        $this->assertSame(1, $batch->equipment()->count());
    }

    public function test_duplicate_workflow_step_number_rejected_by_database(): void
    {
        $batch = $this->batch();

        WorkflowStep::create([
            'batch_id' => $batch->id,
            'step_number' => 1,
            'name' => 'الخطوة الأولى',
            'status' => WorkflowStep::STATUS_PENDING,
        ]);

        $this->assertDuplicateRejected(fn () => WorkflowStep::create([
            'batch_id' => $batch->id,
            'step_number' => 1,
            'name' => 'الخطوة الأولى المكررة',
            'status' => WorkflowStep::STATUS_PENDING,
        ]));

        $this->assertSame(1, $batch->workflowSteps()->count());
    }

    public function test_duplicate_line_clearance_rejected_by_database(): void
    {
        $batch = $this->batch();

        LineClearance::create([
            'batch_id' => $batch->id,
            'status' => LineClearance::STATUS_PENDING,
            'checklist' => LineClearance::defaultChecklist(),
        ]);

        $this->assertDuplicateRejected(fn () => LineClearance::create([
            'batch_id' => $batch->id,
            'status' => LineClearance::STATUS_PENDING,
            'checklist' => LineClearance::defaultChecklist(),
        ]));

        $this->assertSame(1, $batch->lineClearance()->count());
    }

    public function test_batch_reviews_remain_multi_row_capable(): void
    {
        $batch = $this->batch();

        BatchReview::create([
            'batch_id' => $batch->id,
            'status' => BatchReview::STATUS_APPROVED,
            'decision' => BatchReview::STATUS_APPROVED,
            'notes' => 'مراجعة أولى',
            'reviewed_by' => null,
            'reviewed_at' => now(),
        ]);
        BatchReview::create([
            'batch_id' => $batch->id,
            'status' => BatchReview::STATUS_APPROVED,
            'decision' => BatchReview::STATUS_APPROVED,
            'notes' => 'مراجعة ثانية بعد التعليق',
            'reviewed_by' => null,
            'reviewed_at' => now(),
        ]);

        $this->assertSame(2, BatchReview::where('batch_id', $batch->id)->count());
    }

    public function test_batch_reconciliations_remain_multi_row_capable(): void
    {
        $batch = $this->batch();

        BatchReconciliation::create([
            'batch_id' => $batch->id,
            'input_quantity' => 100,
            'output_quantity' => 100,
            'expected_output' => 100,
            'allowed_tolerance' => 2,
            'result' => BatchReconciliation::RESULT_ACCEPTABLE,
        ]);
        BatchReconciliation::create([
            'batch_id' => $batch->id,
            'input_quantity' => 110,
            'output_quantity' => 110,
            'expected_output' => 110,
            'allowed_tolerance' => 2,
            'result' => BatchReconciliation::RESULT_ACCEPTABLE,
        ]);

        $this->assertSame(2, BatchReconciliation::where('batch_id', $batch->id)->count());
    }

    private function batch(): Batch
    {
        return Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-T2-'.uniqid(),
            'product_id' => Product::first()->id,
            'status' => Batch::STATUS_DRAFT,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => null,
        ]);
    }

    private function assertDuplicateRejected(callable $insert): void
    {
        try {
            $insert();
            $this->fail('Duplicate insert was expected to throw a QueryException (SQLSTATE 23000).');
        } catch (QueryException $e) {
            $this->assertSame('23000', $e->errorInfo[0], 'Expected an integrity-constraint violation.');
        }
    }
}
