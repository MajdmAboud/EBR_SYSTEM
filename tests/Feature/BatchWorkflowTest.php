<?php

namespace Tests\Feature;

use App\Models\AuditTrail;
use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Models\BatchMaterial;
use App\Models\Deviation;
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

class BatchWorkflowTest extends TestCase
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

    public function test_operator_can_create_batch_with_auto_step_template(): void
    {
        $operator = $this->user('operator@ebr.local');
        $product = Product::first();

        $response = $this->actingAs($operator)->post(route('batches.store'), [
            'product_id' => $product->id,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
        ]);

        $response->assertRedirect();
        $batch = Batch::first();
        $this->assertNotNull($batch);
        $this->assertSame(Batch::STATUS_DRAFT, $batch->status);
        $this->assertGreaterThan(0, $batch->workflowSteps()->count(), 'قالب الخطوات التلقائي لم يُنشأ');

        // Audit trail was written.
        $this->assertDatabaseHas('audit_trails', ['entity_type' => Batch::class, 'entity_id' => $batch->id, 'action' => 'create']);
    }

    public function test_operator_cannot_jump_from_draft_directly_to_qc(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->createDraftBatch($operator);

        $response = $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_DRAFT, $batch->fresh()->status);
    }

    public function test_full_flow_draft_to_closed(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');

        $batch = $this->createDraftBatch($operator);

        $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_IN_PROGRESS]);
        $this->assertSame(Batch::STATUS_IN_PROGRESS, $batch->fresh()->status);

        // Manufacturing records: materials, equipment, line clearance, IPC, steps.
        $material = $batch->materials()->create([
            'raw_material_id' => RawMaterial::first()->id,
            'theoretical_quantity' => 10,
            'tolerance' => 2,
            'unit' => 'kg',
            'lot_number' => RawMaterial::first()->lot_number,
            'verification_status' => BatchMaterial::VERIFICATION_PENDING,
        ]);
        $this->actingAs($operator)->post(route('batches.materials.verify', [$batch, $material]), ['lot_number' => RawMaterial::first()->lot_number]);
        $this->actingAs($operator)->post(route('batches.materials.dispense', [$batch, $material]), [
            'required_quantity' => 10,
            'actual_quantity' => 10,
        ]);

        $batchEquipment = $batch->equipment()->create([
            'equipment_id' => Equipment::first()->id,
            'usage_date' => now()->toDateString(),
            'verification_status' => BatchEquipment::VERIFICATION_PENDING,
        ]);
        $this->actingAs($operator)->post(route('batches.equipment.verify', [$batch, $batchEquipment]));

        $keys = array_column(LineClearance::defaultChecklist(), 'key');
        $this->actingAs($operator)->post(route('batches.line-clearance.confirm', $batch), ['items' => $keys]);
        $this->actingAs($qa)->post(route('batches.line-clearance.verify', $batch), ['remarks' => 'جاهز']);

        foreach ($batch->workflowSteps as $step) {
            foreach ($step->ipc_requirements ?? [] as $requirement) {
                $value = ((float) $requirement['min_value'] + (float) $requirement['max_value']) / 2;
                $this->actingAs($operator)->post(route('batches.ipc.store', $batch), [
                    'workflow_step_id' => $step->id,
                    'parameter' => $requirement['parameter'],
                    'actual_value' => $value,
                ]);
            }
            $this->actingAs($operator)->post(route('batches.steps.execute', [$batch, $step]), [
                'input_quantity' => 100,
                'output_quantity' => 100,
                'duration_minutes' => 30,
            ]);
        }
        $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $this->assertSame(Batch::STATUS_QC, $batch->fresh()->status);

        // QC adds a result per required test, reviews them, and sends to QA.
        $tests = [
            ['محتوى المادة الفعالة', '95-105%', 'HPLC', '100', '%'],
            ['مظهر', 'أقراص بيضاء سليمة', '', 'مطابق', ''],
            ['وزن القرص', '500mg ± 5%', '', '500', 'mg'],
        ];
        foreach ($tests as [$name, $spec, $method, $value, $unit]) {
            $this->actingAs($qc)->post(route('batches.qc.store', $batch), [
                'test_name' => $name,
                'specification' => $spec,
                'method' => $method,
                'result_value' => $value,
                'unit' => $unit,
                'status' => QcResult::STATUS_PASS,
            ]);
        }
        foreach ($batch->qcResults()->get() as $result) {
            $this->actingAs($qc)->post(route('batches.qc.review', [$batch, $result]));
            $this->assertNotNull($result->fresh()->reviewed_by);
        }
        $this->actingAs($qc)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QA_REVIEW]);
        $this->assertSame(Batch::STATUS_QA_REVIEW, $batch->fresh()->status);

        // QA records reconciliation, approves via the review dashboard, then closes.
        $this->actingAs($qa)->post(route('batches.review.reconciliation', $batch), [
            'input_quantity' => 100,
            'output_quantity' => 100,
            'waste_quantity' => 0,
            'expected_output' => 100,
            'allowed_tolerance' => 2,
        ]);
        $this->actingAs($qa)->post(route('batches.review.approve', $batch), [
            'purpose' => 'مراجعة واعتماد السجل',
            'password' => 'password',
        ]);
        $this->assertSame(Batch::STATUS_APPROVED, $batch->fresh()->status);
        $this->assertDatabaseHas('batch_reviews', ['batch_id' => $batch->id, 'status' => 'approved']);
        $this->assertDatabaseHas('electronic_signatures', ['batch_id' => $batch->id, 'signature_type' => 'approval']);

        $this->actingAs($qa)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_CLOSED, 'password' => 'password']);
        $this->assertSame(Batch::STATUS_CLOSED, $batch->fresh()->status);

        // Audit trail captured the status changes.
        $this->assertDatabaseHas('audit_trails', ['entity_id' => $batch->id, 'action' => 'status_change']);
    }

    public function test_qc_cannot_send_to_qa_with_open_deviation(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');

        $batch = $this->createDraftBatch($operator);
        $batch->update(['status' => Batch::STATUS_QC]);

        QcResult::create([
            'batch_id' => $batch->id,
            'test_name' => 'مظهر',
            'specification' => 'مطابق',
            'result_value' => 'مطابق',
            'status' => QcResult::STATUS_PASS,
            'tested_by' => $qc->id,
            'tested_at' => now(),
            'reviewed_by' => $qc->id,
            'reviewed_at' => now(),
        ]);
        Deviation::create([
            'deviation_code' => 'DEV-TEST-0001',
            'batch_id' => $batch->id,
            'title' => 'انحراف مفتوح',
            'description' => 'اختبار',
            'severity' => 'major',
            'status' => 'open',
            'reported_by' => $operator->id,
            'reported_at' => now(),
        ]);

        $response = $this->actingAs($qc)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QA_REVIEW]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_QC, $batch->fresh()->status);
    }

    public function test_reviewed_fail_result_still_blocks_transition_to_qa(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->createDraftBatch($operator);
        $batch->update(['status' => Batch::STATUS_QC]);

        QcResult::create([
            'batch_id' => $batch->id,
            'test_name' => 'محتوى المادة الفعالة',
            'specification' => '95-105%',
            'result_value' => '80',
            'status' => QcResult::STATUS_FAIL,
            'tested_by' => $qc->id,
            'tested_at' => now(),
            'reviewed_by' => $qc->id,
            'reviewed_at' => now(),
        ]);

        $response = $this->actingAs($qc)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QA_REVIEW]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_QC, $batch->fresh()->status);
    }

    public function test_operator_cannot_access_qa_approval_route(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->createDraftBatch($operator);

        $response = $this->actingAs($operator)->post(route('batches.sign', $batch), [
            'signature_type' => 'approval',
            'purpose' => 'test',
            'password' => 'password',
        ]);
        $response->assertForbidden();
    }

    public function test_on_hold_blocks_mutations_until_resumed(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->createDraftBatch($operator);
        $step = WorkflowStep::create([
            'batch_id' => $batch->id,
            'step_number' => 6,
            'name' => 'خطوة اختبار',
            'status' => WorkflowStep::STATUS_PENDING,
        ]);
        $batch->update(['status' => Batch::STATUS_ON_HOLD]);

        $response = $this->actingAs($operator)->post(route('batches.steps.execute', [$batch, $step]));
        $response->assertStatus(409);
    }

    public function test_step_cannot_be_completed_when_batch_closed(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->createDraftBatch($operator);
        $step = WorkflowStep::create([
            'batch_id' => $batch->id,
            'step_number' => 6,
            'name' => 'خطوة اختبار',
            'status' => WorkflowStep::STATUS_PENDING,
        ]);
        $batch->update(['status' => Batch::STATUS_CLOSED]);

        $response = $this->actingAs($operator)->post(route('batches.steps.execute', [$batch, $step]));
        $response->assertSessionHas('error');
        $this->assertSame(WorkflowStep::STATUS_PENDING, $step->fresh()->status);
    }

    public function test_qc_result_cannot_be_added_when_batch_draft(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->createDraftBatch($operator);

        $response = $this->actingAs($qc)->post(route('batches.qc.store', $batch), [
            'test_name' => 'مظهر',
            'specification' => 'مطابق',
            'result_value' => 'مطابق',
            'status' => QcResult::STATUS_PASS,
        ]);
        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->qcResults()->count());
    }

    public function test_signature_cannot_be_created_when_batch_draft(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->createDraftBatch($operator);

        $response = $this->actingAs($qa)->post(route('batches.sign', $batch), [
            'signature_type' => ElectronicSignature::TYPE_APPROVAL,
            'purpose' => 'اعتماد',
            'password' => 'password',
        ]);
        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->signatures()->count());
    }

    public function test_delete_audit_not_recorded_when_product_in_use(): void
    {
        $admin = $this->user('admin@ebr.local');
        $product = Product::first();
        $this->createDraftBatch($this->user('operator@ebr.local'));

        $response = $this->actingAs($admin)->delete(route('products.destroy', $product));
        $response->assertRedirect();
        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('audit_trails', ['entity_type' => Product::class, 'entity_id' => $product->id, 'action' => 'delete']);
    }

    private function createDraftBatch(User $user): Batch
    {
        $product = Product::first();

        $batch = Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-TEST-'.uniqid(),
            'product_id' => $product->id,
            'status' => Batch::STATUS_DRAFT,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $user->id,
        ]);

        AuditTrail::create([
            'entity_type' => Batch::class,
            'entity_id' => $batch->id,
            'user_id' => $user->id,
            'action' => 'create',
            'description' => 'إنشاء تشغيلة اختبارية',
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
}
