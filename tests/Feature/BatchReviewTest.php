<?php

namespace Tests\Feature;

use App\Exceptions\DuplicateSignatureException;
use App\Models\AuditTrail;
use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Models\BatchMaterial;
use App\Models\BatchReconciliation;
use App\Models\BatchReview;
use App\Models\BatchStepExecution;
use App\Models\Deviation;
use App\Models\ElectronicSignature;
use App\Models\Equipment;
use App\Models\IpcControl;
use App\Models\LineClearance;
use App\Models\Product;
use App\Models\QcResult;
use App\Models\RawMaterial;
use App\Models\User;
use App\Services\BatchReviewService;
use App\Services\ElectronicSignatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Batch Review (P7): the QA dashboard computes every readiness flag server-side
 * from the underlying records; approval is impossible while any flag is false.
 */
class BatchReviewTest extends TestCase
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

    // ------------------------------------------------------------------
    // Happy path
    // ------------------------------------------------------------------

    public function test_qa_can_view_review_dashboard_with_computed_summary(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');

        $batch = $this->toQaReview($operator, $qc, $qa);

        $response = $this->actingAs($qa)->get(route('batches.review.show', $batch));
        $response->assertOk();
        $response->assertSee('مراجعة Batch');
        $response->assertSee('غير جاهز للاعتماد');
    }

    public function test_full_flow_review_approve_then_close(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');

        $batch = $this->readyBatch($operator, $qc, $qa);

        $response = $this->approve($qa, $batch);
        $response->assertRedirect();
        $this->assertSame(Batch::STATUS_APPROVED, $batch->fresh()->status);

        $this->assertDatabaseHas('batch_reviews', ['batch_id' => $batch->id, 'status' => Batch::STATUS_APPROVED]);
        $this->assertDatabaseHas('electronic_signatures', ['batch_id' => $batch->id, 'signature_type' => ElectronicSignature::TYPE_APPROVAL]);
        $review = $batch->review()->first();
        $this->assertDatabaseHas('audit_trails', ['entity_type' => BatchReview::class, 'entity_id' => $review->id, 'action' => 'batch_review_approved']);

        $this->actingAs($qa)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_CLOSED, 'password' => 'password']);
        $this->assertSame(Batch::STATUS_CLOSED, $batch->fresh()->status);
    }

    public function test_approve_requires_correct_password(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->readyBatch($operator, $qc, $qa);

        $response = $this->actingAs($qa)->post(route('batches.review.approve', $batch), [
            'purpose' => 'اعتماد',
            'password' => 'wrong-password',
        ]);
        $response->assertSessionHas('error', 'كلمة المرور غير صحيحة');
        $this->assertSame(Batch::STATUS_QA_REVIEW, $batch->fresh()->status);
    }

    // ------------------------------------------------------------------
    // RBAC
    // ------------------------------------------------------------------

    public function test_operator_cannot_view_review_dashboard(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->createBatch($operator);

        $response = $this->actingAs($operator)->get(route('batches.review.show', $batch));
        $response->assertForbidden();
    }

    public function test_qc_cannot_view_review_dashboard(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->createBatch($operator);

        $response = $this->actingAs($qc)->get(route('batches.review.show', $batch));
        $response->assertForbidden();
    }

    public function test_admin_has_no_review_policy_so_cannot_approve(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $admin = $this->user('admin@ebr.local');
        $batch = $this->readyBatch($operator, $qc, $qa);

        $this->assertSame(403, $this->actingAs($admin)->get(route('batches.review.show', $batch))->status());
        $this->assertSame(403, $this->actingAs($admin)->post(route('batches.review.approve', $batch), [
            'purpose' => 'اعتماد',
            'password' => 'password',
        ])->status());
        $this->assertSame(Batch::STATUS_QA_REVIEW, $batch->fresh()->status);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $product = Product::first();
        $batch = Batch::create([
            'batch_number' => 'BATCH-'.uniqid(),
            'product_id' => $product->id,
            'status' => Batch::STATUS_DRAFT,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $this->user('operator@ebr.local')->id,
        ]);

        $response = $this->get(route('batches.review.show', $batch));
        $response->assertRedirect(route('login'));
    }

    public function test_approval_blocked_outside_qa_review_status(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->createBatch($operator);

        $response = $this->approve($qa, $batch);
        $response->assertSessionHas('error', 'لا يمكن الاعتماد إلا أثناء مراجعة QA');
        $this->assertSame(Batch::STATUS_DRAFT, $batch->fresh()->status);
    }

    public function test_qa_cannot_bypass_review_via_transition(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->toQaReview($operator, $qc, $qa);

        $response = $this->actingAs($qa)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_APPROVED]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_QA_REVIEW, $batch->fresh()->status);
        $this->assertDatabaseMissing('batch_reviews', ['batch_id' => $batch->id]);
    }

    // ------------------------------------------------------------------
    // Readiness flags: a single defect blocks approval
    // ------------------------------------------------------------------

    public function test_approval_blocked_when_material_rejected(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        $batch->materials()->first()->update(['verification_status' => BatchMaterial::VERIFICATION_REJECTED]);

        $this->assertFlagBlocks($qa, $batch, 'materials_ok');
    }

    public function test_approval_blocked_when_equipment_rejected(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        $batch->equipment()->first()->update(['verification_status' => BatchEquipment::VERIFICATION_REJECTED]);

        $this->assertFlagBlocks($qa, $batch, 'equipment_ok');
    }

    public function test_approval_blocked_when_step_execution_oos(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        BatchStepExecution::create([
            'batch_id' => $batch->id,
            'workflow_step_id' => $batch->workflowSteps()->first()->id,
            'validation_status' => BatchStepExecution::VALIDATION_OOS,
            'executed_by' => $operator->id,
            'performed_at' => now(),
            'input_quantity' => 100,
            'output_quantity' => 100,
        ]);

        $this->assertFlagBlocks($qa, $batch, 'steps_ok');
    }

    public function test_approval_blocked_when_ipc_fail(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        IpcControl::create([
            'batch_id' => $batch->id,
            'parameter' => 'فحص بصري',
            'actual_value' => 25,
            'result' => IpcControl::RESULT_FAIL,
            'performed_by' => $operator->id,
            'performed_at' => now(),
        ]);

        $this->assertFlagBlocks($qa, $batch, 'ipc_ok');
    }

    public function test_approval_blocked_when_qc_result_unreviewed(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        $batch->qcResults()->first()->update(['reviewed_by' => null, 'reviewed_at' => null]);

        $this->assertFlagBlocks($qa, $batch, 'qc_ok');
    }

    public function test_approval_blocked_with_open_deviation(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        Deviation::create([
            'deviation_code' => 'DEV-TEST-0001',
            'batch_id' => $batch->id,
            'title' => 'انحراف مفتوح',
            'description' => 'اختبار',
            'severity' => Deviation::SEVERITY_MAJOR,
            'status' => Deviation::STATUS_OPEN,
            'reported_by' => $operator->id,
            'reported_at' => now(),
        ]);

        $this->assertFlagBlocks($qa, $batch, 'deviations_ok');
    }

    public function test_approval_blocked_when_audit_event_missing(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        AuditTrail::where('entity_type', Batch::class)
            ->where('entity_id', $batch->id)
            ->where('action', 'create')
            ->delete();

        $this->assertFlagBlocks($qa, $batch, 'audit_ok');
    }

    public function test_approval_blocked_when_reconciliation_flagged(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        $this->actingAs($qa)->post(route('batches.review.reconciliation', $batch), [
            'input_quantity' => 100,
            'output_quantity' => 80,
            'waste_quantity' => 0,
            'expected_output' => 100,
            'allowed_tolerance' => 2,
        ]);

        $response = $this->actingAs($qa)->get(route('batches.review.show', $batch));
        $response->assertSee('الموازنة خارج الحدود (FLAGGED)');

        $this->assertFlagBlocks($qa, $batch, 'reconciliation_ok');
    }

    public function test_approval_blocked_when_reconciliation_forged(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        $this->actingAs($qa)->post(route('batches.review.reconciliation', $batch), [
            'input_quantity' => 100,
            'output_quantity' => 100,
            'waste_quantity' => 0,
            'expected_output' => 100,
            'allowed_tolerance' => 2,
        ]);

        $reconciliation = $batch->reconciliation()->first();
        $reconciliation->update(['difference' => 5, 'difference_pct' => 5, 'result' => BatchReconciliation::RESULT_ACCEPTABLE]);

        $this->assertFlagBlocks($qa, $batch, 'reconciliation_ok');
    }

    // ------------------------------------------------------------------
    // Rejection
    // ------------------------------------------------------------------

    public function test_reject_requires_notes(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        $response = $this->actingAs($qa)->post(route('batches.review.reject', $batch), ['notes' => '', 'password' => 'password']);
        $response->assertSessionHasErrors('notes');
        $this->assertSame(Batch::STATUS_QA_REVIEW, $batch->fresh()->status);
    }

    public function test_reject_marks_batch_rejected_with_review_record(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        $response = $this->actingAs($qa)->post(route('batches.review.reject', $batch), ['notes' => 'بيانات غير مكتملة', 'password' => 'password']);
        $response->assertRedirect();
        $this->assertSame(Batch::STATUS_REJECTED, $batch->fresh()->status);
        $this->assertDatabaseHas('batch_reviews', ['batch_id' => $batch->id, 'status' => Batch::STATUS_REJECTED]);
        $review = $batch->review()->first();
        $this->assertDatabaseHas('audit_trails', ['entity_type' => BatchReview::class, 'entity_id' => $review->id, 'action' => 'batch_review_rejected']);
        $this->assertDatabaseHas('electronic_signatures', [
            'batch_id' => $batch->id,
            'signature_type' => ElectronicSignature::TYPE_REJECTION,
            'signable_type' => BatchReview::class,
            'signable_id' => $review->id,
            'user_id' => $qa->id,
        ]);
    }

    public function test_reject_requires_password(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        $response = $this->actingAs($qa)->post(route('batches.review.reject', $batch), ['notes' => 'بيانات غير مكتملة']);
        $response->assertSessionHasErrors('password');
        $this->assertSame(Batch::STATUS_QA_REVIEW, $batch->fresh()->status);
        $this->assertDatabaseMissing('batch_reviews', ['batch_id' => $batch->id]);
        $this->assertDatabaseMissing('electronic_signatures', ['batch_id' => $batch->id]);
    }

    public function test_reject_wrong_password_rolls_back_everything(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        $response = $this->actingAs($qa)->post(route('batches.review.reject', $batch), ['notes' => 'بيانات غير مكتملة', 'password' => 'wrong-password']);
        $response->assertSessionHas('error', 'كلمة المرور غير صحيحة');
        $this->assertSame(Batch::STATUS_QA_REVIEW, $batch->fresh()->status);
        $this->assertDatabaseMissing('batch_reviews', ['batch_id' => $batch->id]);
        $this->assertDatabaseMissing('electronic_signatures', ['batch_id' => $batch->id]);
    }

    public function test_operator_cannot_reject(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->createBatch($operator);

        $this->assertSame(403, $this->actingAs($operator)->post(route('batches.review.reject', $batch), [
            'notes' => 'رفض',
            'password' => 'password',
        ])->status());
    }

    public function test_qc_cannot_reject(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->createBatch($operator);

        $this->assertSame(403, $this->actingAs($qc)->post(route('batches.review.reject', $batch), [
            'notes' => 'رفض',
            'password' => 'password',
        ])->status());
    }

    public function test_admin_cannot_reject(): void
    {
        $operator = $this->user('operator@ebr.local');
        $admin = $this->user('admin@ebr.local');
        $batch = $this->createBatch($operator);

        $this->assertSame(403, $this->actingAs($admin)->post(route('batches.review.reject', $batch), [
            'notes' => 'رفض',
            'password' => 'password',
        ])->status());
    }

    public function test_reject_ignores_forged_signature_type(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        $response = $this->actingAs($qa)->post(route('batches.review.reject', $batch), [
            'notes' => 'بيانات غير مكتملة',
            'password' => 'password',
            'signature_type' => ElectronicSignature::TYPE_APPROVAL,
        ]);
        $response->assertRedirect();
        $this->assertSame(Batch::STATUS_REJECTED, $batch->fresh()->status);
        $this->assertDatabaseHas('electronic_signatures', ['batch_id' => $batch->id, 'signature_type' => ElectronicSignature::TYPE_REJECTION]);
        $this->assertDatabaseMissing('electronic_signatures', ['batch_id' => $batch->id, 'signature_type' => ElectronicSignature::TYPE_APPROVAL]);
    }

    public function test_duplicate_rejection_signature_for_same_review_blocked(): void
    {
        [$operator, $qc, $qa, $batch] = $this->readyComponents();

        $review = BatchReview::create([
            'batch_id' => $batch->id,
            'status' => BatchReview::STATUS_REJECTED,
            'decision' => BatchReview::STATUS_REJECTED,
            'notes' => 'بيانات غير مكتملة',
            'reviewed_by' => $qa->id,
            'reviewed_at' => now(),
        ]);

        $service = app(ElectronicSignatureService::class);
        $service->create(ElectronicSignature::TYPE_REJECTION, $review, $batch, $qa, 'password');

        $this->expectException(DuplicateSignatureException::class);
        $service->create(ElectronicSignature::TYPE_REJECTION, $review, $batch, $qa, 'password');
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function assertFlagBlocks(User $qa, Batch $batch, string $flag): void
    {
        $response = $this->approve($qa, $batch);
        $response->assertSessionHas('error', 'لا يمكن الاعتماد — يوجد فحص واحد أو أكثر غير مكتمل');
        $this->assertSame(Batch::STATUS_QA_REVIEW, $batch->fresh()->status);
        $this->assertDatabaseMissing('batch_reviews', ['batch_id' => $batch->id, 'status' => Batch::STATUS_APPROVED]);

        $service = app(BatchReviewService::class);
        $summary = $service->compute($batch->fresh()->load(['materials.rawMaterial', 'equipment.equipment', 'workflowSteps.executions', 'ipcControls', 'qcResults', 'deviations', 'reconciliation', 'stepExecutions', 'lineClearance']));
        $this->assertFalse($summary['flags'][$flag], 'العلم '.$flag.' كان يجب أن يمنع الاعتماد');
        $this->assertFalse($summary['all_ok']);
    }

    private function readyComponents(): array
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');

        return [$operator, $qc, $qa, $this->readyBatch($operator, $qc, $qa)];
    }

    private function approve(User $qa, Batch $batch): TestResponse
    {
        return $this->actingAs($qa)->post(route('batches.review.approve', $batch), [
            'purpose' => 'مراجعة واعتماد السجل',
            'password' => 'password',
        ]);
    }

    private function createBatch(User $user): Batch
    {
        $this->actingAs($user)->post(route('batches.store'), [
            'product_id' => Product::first()->id,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
        ]);

        return Batch::latest('id')->first();
    }

    private function manufacture(User $operator, User $qa, Batch $batch): void
    {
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
        }

        foreach ($batch->workflowSteps as $step) {
            $this->actingAs($operator)->post(route('batches.steps.execute', [$batch, $step]), [
                'input_quantity' => 100,
                'output_quantity' => 100,
                'duration_minutes' => 30,
            ]);
        }
    }

    private function runQcFlow(User $qc, Batch $batch): void
    {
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
        }
    }

    private function toQaReview(User $operator, User $qc, User $qa): Batch
    {
        $batch = $this->createBatch($operator);
        $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_IN_PROGRESS]);
        $this->manufacture($operator, $qa, $batch);
        $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $this->runQcFlow($qc, $batch);
        $this->actingAs($qc)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QA_REVIEW]);

        return $batch->fresh();
    }

    private function readyBatch(User $operator, User $qc, User $qa): Batch
    {
        $batch = $this->toQaReview($operator, $qc, $qa);

        $this->actingAs($qa)->post(route('batches.review.reconciliation', $batch), [
            'input_quantity' => 100,
            'output_quantity' => 100,
            'waste_quantity' => 0,
            'expected_output' => 100,
            'allowed_tolerance' => 2,
        ]);

        return $batch->fresh();
    }
}
