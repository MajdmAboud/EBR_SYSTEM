<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\BatchMaterial;
use App\Models\LineClearance;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\User;
use App\Models\WorkflowStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaterialVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function batchFor(User $user): Batch
    {
        $batch = Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-TEST-'.uniqid(),
            'product_id' => Product::first()->id,
            'status' => Batch::STATUS_IN_PROGRESS,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $user->id,
        ]);

        foreach (['خلط المواد الخام', 'تشكيل/تلبيس', 'التغليف الأولي', 'التغليف النهائي', 'الفحص البصري'] as $i => $name) {
            WorkflowStep::create([
                'batch_id' => $batch->id,
                'step_number' => $i + 1,
                'name' => $name,
                'status' => WorkflowStep::STATUS_PENDING,
            ]);
        }

        LineClearance::create([
            'batch_id' => $batch->id,
            'status' => LineClearance::STATUS_PENDING,
            'checklist' => LineClearance::defaultChecklist(),
        ]);

        return $batch;
    }

    private function addMaterial(Batch $batch, ?RawMaterial $material = null, array $overrides = []): BatchMaterial
    {
        $material ??= RawMaterial::where('code', 'RM-001')->firstOrFail();

        return BatchMaterial::create(array_merge([
            'batch_id' => $batch->id,
            'raw_material_id' => $material->id,
            'theoretical_quantity' => 100,
            'tolerance' => 2,
            'unit' => 'kg',
            'lot_number' => $material->lot_number,
            'verification_status' => BatchMaterial::VERIFICATION_PENDING,
        ], $overrides));
    }

    private function completeSteps(Batch $batch, User $user): void
    {
        foreach ($batch->workflowSteps as $step) {
            $this->actingAs($user)->post(route('batches.steps.execute', [$batch, $step]), [
                'input_quantity' => 100,
                'output_quantity' => 100,
                'duration_minutes' => 30,
            ]);
        }
    }

    private function approveLineClearance(Batch $batch, User $operator, User $qa): void
    {
        $this->actingAs($operator)->post(route('batches.line-clearance.confirm', $batch), [
            'items' => array_column(LineClearance::defaultChecklist(), 'key'),
        ]);
        $this->actingAs($qa)->post(route('batches.line-clearance.verify', $batch), ['remarks' => 'جاهز']);
    }

    public function test_operator_can_add_material_to_batch(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $rm = RawMaterial::where('code', 'RM-001')->firstOrFail();

        $response = $this->actingAs($operator)->post(route('batches.materials.store', $batch), [
            'raw_material_id' => $rm->id,
            'theoretical_quantity' => 100,
            'tolerance' => 2,
            'unit' => 'kg',
            'lot_number' => $rm->lot_number,
        ]);

        $response->assertRedirect();
        $material = $batch->materials()->first();
        $this->assertNotNull($material);
        $this->assertSame(BatchMaterial::VERIFICATION_PENDING, $material->verification_status);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => BatchMaterial::class, 'entity_id' => $material->id, 'action' => 'material_add']);
    }

    public function test_operator_cannot_add_material_to_draft_batch(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $batch->update(['status' => Batch::STATUS_DRAFT]);
        $rm = RawMaterial::where('code', 'RM-001')->firstOrFail();

        $response = $this->actingAs($operator)->post(route('batches.materials.store', $batch), [
            'raw_material_id' => $rm->id,
            'theoretical_quantity' => 100,
            'tolerance' => 2,
            'unit' => 'kg',
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->materials()->count());
    }

    public function test_operator_can_verify_material_with_matching_lot(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $material = $this->addMaterial($batch);

        $response = $this->actingAs($operator)->post(route('batches.materials.verify', [$batch, $material]), [
            'lot_number' => 'LOT-2026-001',
        ]);

        $response->assertRedirect();
        $this->assertSame(BatchMaterial::VERIFICATION_VERIFIED, $material->fresh()->verification_status);
        $this->assertSame($operator->id, $material->fresh()->verified_by);
        $this->assertNotNull($material->fresh()->verified_at);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => BatchMaterial::class, 'entity_id' => $material->id, 'action' => 'material_verify']);
    }

    public function test_verify_rejects_wrong_lot(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $material = $this->addMaterial($batch);

        $response = $this->actingAs($operator)->post(route('batches.materials.verify', [$batch, $material]), [
            'lot_number' => 'LOT-WRONG-999',
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(BatchMaterial::VERIFICATION_REJECTED, $material->fresh()->verification_status);
    }

    public function test_verify_rejects_inactive_material(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $rm = RawMaterial::create([
            'code' => 'RM-INACTIVE', 'name' => 'مادة غير نشطة', 'quantity' => 10, 'unit' => 'kg',
            'lot_number' => 'LOT-INACTIVE', 'is_active' => false,
        ]);
        $material = $this->addMaterial($batch, $rm);

        $response = $this->actingAs($operator)->post(route('batches.materials.verify', [$batch, $material]), [
            'lot_number' => 'LOT-INACTIVE',
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(BatchMaterial::VERIFICATION_REJECTED, $material->fresh()->verification_status);
    }

    public function test_verify_rejects_expired_material(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $rm = RawMaterial::create([
            'code' => 'RM-EXP', 'name' => 'مادة منتهية', 'quantity' => 10, 'unit' => 'kg',
            'lot_number' => 'LOT-EXP', 'expiry_date' => now()->subDay()->toDateString(), 'is_active' => true,
        ]);
        $material = $this->addMaterial($batch, $rm);

        $response = $this->actingAs($operator)->post(route('batches.materials.verify', [$batch, $material]), [
            'lot_number' => 'LOT-EXP',
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(BatchMaterial::VERIFICATION_REJECTED, $material->fresh()->verification_status);
    }

    public function test_dispense_requires_verified_material(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $material = $this->addMaterial($batch);

        $response = $this->actingAs($operator)->post(route('batches.materials.dispense', [$batch, $material]), [
            'required_quantity' => 100,
            'actual_quantity' => 99.5,
        ]);

        $response->assertSessionHas('error');
        $this->assertNull($material->fresh()->dispensed_at);
    }

    public function test_dispense_rejects_zero_or_negative_quantity(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $material = $this->addMaterial($batch);
        $material->update(['verification_status' => BatchMaterial::VERIFICATION_VERIFIED]);

        $response = $this->actingAs($operator)->post(route('batches.materials.dispense', [$batch, $material]), [
            'required_quantity' => 100,
            'actual_quantity' => 0,
        ]);

        $response->assertSessionHasErrors('actual_quantity');
        $this->assertNull($material->fresh()->dispensed_at);
    }

    public function test_dispense_within_tolerance_succeeds(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $material = $this->addMaterial($batch);
        $material->update(['verification_status' => BatchMaterial::VERIFICATION_VERIFIED]);

        $response = $this->actingAs($operator)->post(route('batches.materials.dispense', [$batch, $material]), [
            'required_quantity' => 100,
            'actual_quantity' => 99.5,
        ]);

        $response->assertRedirect();
        $fresh = $material->fresh();
        $this->assertSame($operator->id, $fresh->dispensed_by);
        $this->assertNotNull($fresh->dispensed_at);
        $this->assertTrue((float) $fresh->difference === -0.5);
        $this->assertTrue((float) $fresh->difference_pct === -0.5);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => BatchMaterial::class, 'entity_id' => $material->id, 'action' => 'material_dispense']);
    }

    public function test_out_of_tolerance_dispense_blocks_transition_to_qc(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->batchFor($operator);
        $material = $this->addMaterial($batch);
        $material->update(['verification_status' => BatchMaterial::VERIFICATION_VERIFIED]);
        $this->completeSteps($batch, $operator);
        $this->approveLineClearance($batch, $operator, $qa);

        $this->actingAs($operator)->post(route('batches.materials.dispense', [$batch, $material]), [
            'required_quantity' => 100,
            'actual_quantity' => 105,
        ]);
        $this->assertTrue((float) $material->fresh()->difference_pct === 5.0);

        $response = $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_IN_PROGRESS, $batch->fresh()->status);
    }

    public function test_transition_to_qc_blocked_until_materials_verified(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->batchFor($operator);
        $this->addMaterial($batch);
        $this->completeSteps($batch, $operator);
        $this->approveLineClearance($batch, $operator, $qa);

        $response = $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_IN_PROGRESS, $batch->fresh()->status);

        $material = $batch->materials()->first();
        $this->actingAs($operator)->post(route('batches.materials.verify', [$batch, $material]), ['lot_number' => 'LOT-2026-001']);
        $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $this->assertSame(Batch::STATUS_QC, $batch->fresh()->status);
    }

    public function test_operator_cannot_dispense_when_batch_not_in_progress(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $material = $this->addMaterial($batch);
        $material->update(['verification_status' => BatchMaterial::VERIFICATION_VERIFIED]);
        $batch->update(['status' => Batch::STATUS_CLOSED]);

        $response = $this->actingAs($operator)->post(route('batches.materials.dispense', [$batch, $material]), [
            'required_quantity' => 100,
            'actual_quantity' => 100,
        ]);

        $response->assertSessionHas('error');
        $this->assertNull($material->fresh()->dispensed_at);
    }

    public function test_qc_cannot_verify_materials(): void
    {
        $qc = $this->user('qc@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $material = $this->addMaterial($batch);

        $response = $this->actingAs($qc)->post(route('batches.materials.verify', [$batch, $material]), ['lot_number' => 'LOT-2026-001']);
        $response->assertForbidden();
        $this->assertSame(BatchMaterial::VERIFICATION_PENDING, $material->fresh()->verification_status);
    }

    public function test_guest_cannot_add_material(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $response = $this->post(route('batches.materials.store', $batch), ['raw_material_id' => 1]);
        $response->assertRedirect(route('login'));
    }
}
