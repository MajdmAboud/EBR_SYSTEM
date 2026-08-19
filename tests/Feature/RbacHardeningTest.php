<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Models\BatchMaterial;
use App\Models\ElectronicSignature;
use App\Models\Equipment;
use App\Models\LineClearance;
use App\Models\Product;
use App\Models\QcResult;
use App\Models\RawMaterial;
use App\Models\User;
use App\Models\WorkflowStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * P9.3 — RBAC hardening: the Administrator role is technical/system
 * administration only. It must never act as manufacturing, QC or QA execution
 * even though the seeder grants it every permission. Every operational action
 * is enforced server-side (service/controller), not by hiding buttons.
 */
class RbacHardeningTest extends TestCase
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

    private function batch(User $creator, string $status): Batch
    {
        return Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-R-'.uniqid(),
            'product_id' => Product::first()->id,
            'status' => $status,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $creator->id,
        ]);
    }

    private function inProgressBatch(User $creator): Batch
    {
        $batch = $this->batch($creator, Batch::STATUS_IN_PROGRESS);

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

    // ------------------------------------------------------------------
    // Manufacturing steps
    // ------------------------------------------------------------------

    public function test_admin_cannot_execute_manufacturing_step(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->inProgressBatch($operator);
        $step = $batch->workflowSteps()->first();

        $response = $this->actingAs($admin)->post(route('batches.steps.execute', [$batch, $step]), [
            'input_quantity' => 100,
            'output_quantity' => 100,
        ]);
        $response->assertSessionHas('error');
        $this->assertSame(WorkflowStep::STATUS_PENDING, $step->fresh()->status);
        $this->assertSame(0, $batch->stepExecutions()->count());
    }

    public function test_operator_can_execute_manufacturing_step(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->inProgressBatch($operator);
        $step = $batch->workflowSteps()->first();

        $this->actingAs($operator)->post(route('batches.steps.execute', [$batch, $step]), [
            'input_quantity' => 100,
            'output_quantity' => 100,
        ])->assertSessionHas('success');
        $this->assertSame(WorkflowStep::STATUS_COMPLETED, $step->fresh()->status);
        $this->assertSame(1, $batch->stepExecutions()->count());
    }

    // ------------------------------------------------------------------
    // Batch materials
    // ------------------------------------------------------------------

    public function test_admin_cannot_add_batch_material(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->inProgressBatch($operator);

        $response = $this->actingAs($admin)->post(route('batches.materials.store', $batch), [
            'raw_material_id' => RawMaterial::first()->id,
            'theoretical_quantity' => 10,
            'tolerance' => 2,
        ]);
        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->materials()->count());
    }

    public function test_admin_cannot_verify_batch_material(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->inProgressBatch($operator);
        $material = $batch->materials()->create([
            'raw_material_id' => RawMaterial::first()->id,
            'theoretical_quantity' => 10,
            'tolerance' => 2,
            'unit' => 'kg',
            'verification_status' => BatchMaterial::VERIFICATION_PENDING,
        ]);

        $response = $this->actingAs($admin)->post(route('batches.materials.verify', [$batch, $material]), [
            'lot_number' => RawMaterial::first()->lot_number,
        ]);
        $response->assertSessionHas('error');
        $this->assertSame(BatchMaterial::VERIFICATION_PENDING, $material->fresh()->verification_status);
    }

    public function test_admin_cannot_dispense_batch_material(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->inProgressBatch($operator);
        $material = $batch->materials()->create([
            'raw_material_id' => RawMaterial::first()->id,
            'theoretical_quantity' => 10,
            'tolerance' => 2,
            'unit' => 'kg',
            'verification_status' => BatchMaterial::VERIFICATION_VERIFIED,
        ]);

        $response = $this->actingAs($admin)->post(route('batches.materials.dispense', [$batch, $material]), [
            'required_quantity' => 10,
            'actual_quantity' => 10,
        ]);
        $response->assertSessionHas('error');
        $this->assertNull($material->fresh()->dispensed_at);
    }

    // ------------------------------------------------------------------
    // Batch equipment
    // ------------------------------------------------------------------

    public function test_admin_cannot_add_batch_equipment(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->inProgressBatch($operator);

        $response = $this->actingAs($admin)->post(route('batches.equipment.store', $batch), [
            'equipment_id' => Equipment::first()->id,
        ]);
        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->equipment()->count());
    }

    public function test_admin_cannot_verify_batch_equipment(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->inProgressBatch($operator);
        $batchEquipment = $batch->equipment()->create([
            'equipment_id' => Equipment::first()->id,
            'usage_date' => now()->toDateString(),
            'verification_status' => BatchEquipment::VERIFICATION_PENDING,
        ]);

        $response = $this->actingAs($admin)->post(route('batches.equipment.verify', [$batch, $batchEquipment]));
        $response->assertSessionHas('error');
        $this->assertSame(BatchEquipment::VERIFICATION_PENDING, $batchEquipment->fresh()->verification_status);
    }

    // ------------------------------------------------------------------
    // Line clearance
    // ------------------------------------------------------------------

    public function test_admin_cannot_confirm_line_clearance(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->inProgressBatch($operator);
        $keys = array_column(LineClearance::defaultChecklist(), 'key');

        $response = $this->actingAs($admin)->post(route('batches.line-clearance.confirm', $batch), ['items' => $keys]);
        $response->assertSessionHas('error');
        $this->assertNull($batch->lineClearance->fresh()->confirmed_by);
    }

    public function test_admin_cannot_verify_line_clearance(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->inProgressBatch($operator);
        $keys = array_column(LineClearance::defaultChecklist(), 'key');
        $this->actingAs($operator)->post(route('batches.line-clearance.confirm', $batch), ['items' => $keys]);

        $response = $this->actingAs($admin)->post(route('batches.line-clearance.verify', $batch), ['remarks' => 'جاهز']);
        $response->assertSessionHas('error');
        $this->assertNotEquals(LineClearance::STATUS_APPROVED, $batch->lineClearance->fresh()->status);
    }

    // ------------------------------------------------------------------
    // IPC
    // ------------------------------------------------------------------

    public function test_admin_cannot_record_ipc(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->inProgressBatch($operator);

        $response = $this->actingAs($admin)->post(route('batches.ipc.store', $batch), [
            'parameter' => 'درجة حرارة الخلط',
            'actual_value' => 25,
        ]);
        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->ipcControls()->count());
    }

    // ------------------------------------------------------------------
    // QC actions
    // ------------------------------------------------------------------

    public function test_admin_cannot_store_qc_result(): void
    {
        $admin = $this->user('admin@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->batch($qc, Batch::STATUS_QC);

        $response = $this->actingAs($admin)->post(route('batches.qc.store', $batch), [
            'test_name' => 'مظهر',
            'specification' => 'مطابق',
            'result_value' => 'مطابق',
            'status' => QcResult::STATUS_PASS,
        ]);
        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->qcResults()->count());
    }

    public function test_qc_can_store_qc_result(): void
    {
        $qc = $this->user('qc@ebr.local');
        $batch = $this->batch($qc, Batch::STATUS_QC);

        $this->actingAs($qc)->post(route('batches.qc.store', $batch), [
            'test_name' => 'مظهر',
            'specification' => 'مطابق',
            'result_value' => 'مطابق',
            'status' => QcResult::STATUS_PASS,
        ])->assertSessionHas('success');
        $this->assertSame(1, $batch->qcResults()->count());
    }

    public function test_admin_cannot_review_qc_result(): void
    {
        $admin = $this->user('admin@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->batch($qc, Batch::STATUS_QC);
        $result = $batch->qcResults()->create([
            'test_name' => 'مظهر',
            'specification' => 'مطابق',
            'result_value' => 'مطابق',
            'status' => QcResult::STATUS_PASS,
            'tested_by' => $qc->id,
            'tested_at' => now(),
        ]);

        $response = $this->actingAs($admin)->post(route('batches.qc.review', [$batch, $result]));
        $response->assertSessionHas('error');
        $this->assertNull($result->fresh()->reviewed_by);
    }

    public function test_qc_can_review_qc_result(): void
    {
        $qc = $this->user('qc@ebr.local');
        $batch = $this->batch($qc, Batch::STATUS_QC);
        $result = $batch->qcResults()->create([
            'test_name' => 'مظهر',
            'specification' => 'مطابق',
            'result_value' => 'مطابق',
            'status' => QcResult::STATUS_PASS,
            'tested_by' => $qc->id,
            'tested_at' => now(),
        ]);

        $this->actingAs($qc)->post(route('batches.qc.review', [$batch, $result]))->assertSessionHas('success');
        $this->assertSame($qc->id, $result->fresh()->reviewed_by);
    }

    // ------------------------------------------------------------------
    // Electronic signature (QA only)
    // ------------------------------------------------------------------

    public function test_admin_cannot_create_any_signature_type(): void
    {
        $admin = $this->user('admin@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->batch($qa, Batch::STATUS_QA_REVIEW);

        $response = $this->actingAs($admin)->post(route('batches.sign', $batch), [
            'signature_type' => ElectronicSignature::TYPE_APPROVAL,
            'purpose' => 'اعتماد',
            'password' => 'password',
        ]);
        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->signatures()->count());
    }

    // ------------------------------------------------------------------
    // Workflow transitions
    // ------------------------------------------------------------------

    public function test_admin_cannot_transition_batch(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batch($operator, Batch::STATUS_DRAFT);

        $response = $this->actingAs($admin)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_IN_PROGRESS]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_DRAFT, $batch->fresh()->status);
    }

    public function test_operator_can_transition_draft_to_in_progress(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batch($operator, Batch::STATUS_DRAFT);

        $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_IN_PROGRESS])
            ->assertSessionHas('success');
        $this->assertSame(Batch::STATUS_IN_PROGRESS, $batch->fresh()->status);
    }
}
