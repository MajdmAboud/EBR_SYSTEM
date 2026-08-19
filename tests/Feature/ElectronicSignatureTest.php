<?php

namespace Tests\Feature;

use App\Exceptions\DuplicateSignatureException;
use App\Models\Batch;
use App\Models\BatchReview;
use App\Models\BatchStepExecution;
use App\Models\Deviation;
use App\Models\ElectronicSignature;
use App\Models\Product;
use App\Models\QcResult;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowStep;
use App\Services\ElectronicSignatureService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * P9.4 — Electronic Signature Hardening and Context Binding.
 *
 * Every signature type is validated through ElectronicSignatureService against a
 * server-side matrix (role + permission + signable context + workflow state +
 * password re-authentication). The signature type is never derived from the
 * request, signatures are bound to the actual signable record and batch, and
 * duplicate signatures are prevented both at service level and database level.
 */
class ElectronicSignatureTest extends TestCase
{
    use RefreshDatabase;

    private ElectronicSignatureService $signatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->signatures = app(ElectronicSignatureService::class);
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function makeBatch(User $createdBy, string $status = Batch::STATUS_DRAFT): Batch
    {
        return Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-SIG-'.uniqid(),
            'product_id' => Product::first()->id,
            'status' => $status,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $createdBy->id,
        ]);
    }

    private function makeReview(Batch $batch, User $reviewer, string $status = BatchReview::STATUS_IN_REVIEW): BatchReview
    {
        return BatchReview::create([
            'batch_id' => $batch->id,
            'status' => $status,
            'decision' => $status,
            'notes' => 'مراجعة اختبارية',
            'review_summary' => ['all_ok' => true, 'checked_at' => now()->toDateTimeString(), 'flags' => []],
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);
    }

    private function makeQcResult(Batch $batch, User $qc): QcResult
    {
        return QcResult::create([
            'batch_id' => $batch->id,
            'test_name' => 'مظهر',
            'specification' => 'مطابق',
            'result_value' => 'مطابق',
            'status' => QcResult::STATUS_PASS,
            'tested_by' => $qc->id,
            'tested_at' => now(),
        ]);
    }

    private function makeReviewedDeviation(Batch $batch, User $operator, User $qa): Deviation
    {
        return Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-SIG-'.uniqid(),
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
            'status' => Deviation::STATUS_REVIEWED,
            'reported_by' => $operator->id,
            'reported_at' => now(),
            'investigation_notes' => 'السبب معروف',
            'resolution_notes' => 'تمت المعالجة',
            'resolved_by' => $operator->id,
            'resolved_at' => now(),
            'reviewed_by' => $qa->id,
            'reviewed_at' => now(),
            'review_notes' => 'مقبول',
        ]);
    }

    // ------------------------------------------------------------------
    // Service-level: successful contextual signatures
    // ------------------------------------------------------------------

    public function test_approval_signature_created_with_context(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $review = $this->makeReview($batch, $qa);

        $signature = $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $review, $batch, $qa, 'password', 'اعتماد', '127.0.0.1');

        $this->assertDatabaseHas('electronic_signatures', [
            'id' => $signature->id,
            'batch_id' => $batch->id,
            'user_id' => $qa->id,
            'signature_type' => ElectronicSignature::TYPE_APPROVAL,
            'name' => $qa->name,
            'purpose' => 'اعتماد',
            'ip_address' => '127.0.0.1',
            'signable_type' => BatchReview::class,
            'signable_id' => $review->id,
        ]);
        $this->assertNotNull($signature->signed_at);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => ElectronicSignature::class, 'entity_id' => $signature->id, 'action' => 'sign']);
    }

    public function test_default_purpose_applied_when_omitted(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $review = $this->makeReview($batch, $qa);

        $signature = $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $review, $batch, $qa, 'password');

        $this->assertNotNull($signature->purpose);
        $this->assertNotSame('', $signature->purpose);
    }

    public function test_execution_signature_requires_operator_and_step_context(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->makeBatch($operator, Batch::STATUS_IN_PROGRESS);
        $step = WorkflowStep::create([
            'batch_id' => $batch->id,
            'step_number' => 1,
            'name' => 'خطوة التحضير',
            'status' => WorkflowStep::STATUS_COMPLETED,
        ]);
        $execution = BatchStepExecution::create([
            'batch_id' => $batch->id,
            'workflow_step_id' => $step->id,
            'executed_by' => $operator->id,
            'started_at' => now(),
            'completed_at' => now(),
            'actual_value' => 5,
            'validation_status' => BatchStepExecution::VALIDATION_WITHIN,
        ]);

        $signature = $this->signatures->create(ElectronicSignature::TYPE_EXECUTION, $execution, $batch, $operator, 'password');

        $this->assertDatabaseHas('electronic_signatures', [
            'id' => $signature->id,
            'signature_type' => ElectronicSignature::TYPE_EXECUTION,
            'signable_type' => BatchStepExecution::class,
            'signable_id' => $execution->id,
        ]);
    }

    public function test_qc_signature_requires_qc_and_result_context(): void
    {
        $qc = $this->user('qc@ebr.local');
        $batch = $this->makeBatch($qc, Batch::STATUS_QC);
        $result = $this->makeQcResult($batch, $qc);

        $signature = $this->signatures->create(ElectronicSignature::TYPE_QC, $result, $batch, $qc, 'password');

        $this->assertDatabaseHas('electronic_signatures', [
            'id' => $signature->id,
            'signature_type' => ElectronicSignature::TYPE_QC,
            'signable_type' => QcResult::class,
            'signable_id' => $result->id,
        ]);
    }

    public function test_batch_closure_signature_created_for_approved_batch(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_APPROVED);

        $signature = $this->signatures->create(ElectronicSignature::TYPE_BATCH_CLOSURE, $batch, $batch, $qa, 'password');

        $this->assertDatabaseHas('electronic_signatures', [
            'id' => $signature->id,
            'signature_type' => ElectronicSignature::TYPE_BATCH_CLOSURE,
            'signable_type' => Batch::class,
            'signable_id' => $batch->id,
        ]);
    }

    public function test_deviation_closure_signature_created(): void
    {
        $qa = $this->user('qa@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->makeBatch($operator, Batch::STATUS_IN_PROGRESS);
        $deviation = $this->makeReviewedDeviation($batch, $operator, $qa);

        $signature = $this->signatures->create(ElectronicSignature::TYPE_DEVIATION_CLOSURE, $deviation, $batch, $qa, 'password');

        $this->assertDatabaseHas('electronic_signatures', [
            'id' => $signature->id,
            'signature_type' => ElectronicSignature::TYPE_DEVIATION_CLOSURE,
            'signable_type' => Deviation::class,
            'signable_id' => $deviation->id,
        ]);
    }

    // ------------------------------------------------------------------
    // Service-level: validations
    // ------------------------------------------------------------------

    public function test_invalid_signature_type_rejected(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $review = $this->makeReview($batch, $qa);

        $this->expectException(\RuntimeException::class);
        $this->signatures->create('forged_type', $review, $batch, $qa, 'password');
    }

    public function test_signable_type_mismatch_rejected(): void
    {
        $qa = $this->user('qa@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $result = $this->makeQcResult($batch, $qc);

        $this->expectException(\RuntimeException::class);
        $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $result, $batch, $qa, 'password');
    }

    public function test_wrong_role_rejected(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->makeBatch($operator, Batch::STATUS_QA_REVIEW);
        $review = $this->makeReview($batch, $operator);

        $this->expectException(\RuntimeException::class);
        $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $review, $batch, $operator, 'password');
    }

    public function test_admin_role_rejected_even_with_all_permissions(): void
    {
        $admin = $this->user('admin@ebr.local');
        $batch = $this->makeBatch($admin, Batch::STATUS_QA_REVIEW);
        $review = $this->makeReview($batch, $admin);

        $this->expectException(\RuntimeException::class);
        $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $review, $batch, $admin, 'password');
    }

    public function test_missing_permission_rejected(): void
    {
        $qa = $this->user('qa@ebr.local');
        Role::where('name', 'qa')->first()->permissions()->detach();
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $review = $this->makeReview($batch, $qa);

        $this->expectException(\RuntimeException::class);
        $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $review, $batch, $qa, 'password');
    }

    public function test_wrong_password_rejected(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $review = $this->makeReview($batch, $qa);

        $this->expectException(\RuntimeException::class);
        $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $review, $batch, $qa, 'wrong-password');
    }

    public function test_cross_batch_context_rejected(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batchA = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $batchB = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $reviewA = $this->makeReview($batchA, $qa);

        $this->expectException(\RuntimeException::class);
        $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $reviewA, $batchB, $qa, 'password');
    }

    public function test_wrong_workflow_state_rejected(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_DRAFT);
        $review = $this->makeReview($batch, $qa);

        $this->expectException(\RuntimeException::class);
        $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $review, $batch, $qa, 'password');
    }

    public function test_batch_closure_wrong_state_rejected(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_DRAFT);

        $this->expectException(\RuntimeException::class);
        $this->signatures->create(ElectronicSignature::TYPE_BATCH_CLOSURE, $batch, $batch, $qa, 'password');
    }

    public function test_batch_closure_wrong_role_rejected(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->makeBatch($operator, Batch::STATUS_APPROVED);

        $this->expectException(\RuntimeException::class);
        $this->signatures->create(ElectronicSignature::TYPE_BATCH_CLOSURE, $batch, $batch, $operator, 'password');
    }

    public function test_deviation_closure_wrong_role_rejected(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->makeBatch($operator, Batch::STATUS_IN_PROGRESS);
        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-SIG-'.uniqid(),
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
            'status' => Deviation::STATUS_REVIEWED,
            'reported_by' => $operator->id,
            'reported_at' => now(),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->signatures->create(ElectronicSignature::TYPE_DEVIATION_CLOSURE, $deviation, $batch, $operator, 'password');
    }

    // ------------------------------------------------------------------
    // Service-level: duplicates
    // ------------------------------------------------------------------

    public function test_duplicate_context_rejected(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $review = $this->makeReview($batch, $qa);

        $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $review, $batch, $qa, 'password');

        $this->expectException(DuplicateSignatureException::class);
        $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $review, $batch, $qa, 'password');
    }

    public function test_same_signature_type_for_distinct_signables_is_distinct_context(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batchA = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $batchB = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $reviewA = $this->makeReview($batchA, $qa);
        $reviewB = $this->makeReview($batchB, $qa);

        $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $reviewA, $batchA, $qa, 'password');
        $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $reviewB, $batchB, $qa, 'password');

        $this->assertSame(2, ElectronicSignature::count());
    }

    // ------------------------------------------------------------------
    // HTTP: sign endpoint (type never trusted from the request)
    // ------------------------------------------------------------------

    public function test_qa_can_sign_approval_via_http_with_context(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $review = $this->makeReview($batch, $qa);

        $response = $this->actingAs($qa)->post(route('batches.sign', $batch), [
            'purpose' => 'اعتماد التوقيع',
            'password' => 'password',
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('electronic_signatures', [
            'batch_id' => $batch->id,
            'user_id' => $qa->id,
            'signature_type' => ElectronicSignature::TYPE_APPROVAL,
            'signable_type' => BatchReview::class,
            'signable_id' => $review->id,
        ]);
    }

    public function test_http_sign_ignores_forged_signature_type(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $this->makeReview($batch, $qa);

        $response = $this->actingAs($qa)->post(route('batches.sign', $batch), [
            'signature_type' => ElectronicSignature::TYPE_EXECUTION,
            'purpose' => 'محاولة تزوير',
            'password' => 'password',
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('electronic_signatures', ['batch_id' => $batch->id, 'signature_type' => ElectronicSignature::TYPE_APPROVAL]);
        $this->assertDatabaseMissing('electronic_signatures', ['batch_id' => $batch->id, 'signature_type' => ElectronicSignature::TYPE_EXECUTION]);
    }

    public function test_http_sign_duplicate_blocked(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $this->makeReview($batch, $qa);

        $this->actingAs($qa)->post(route('batches.sign', $batch), ['purpose' => 'اعتماد', 'password' => 'password']);
        $response = $this->actingAs($qa)->post(route('batches.sign', $batch), ['purpose' => 'اعتماد', 'password' => 'password']);

        $response->assertSessionHas('error');
        $this->assertSame(1, $batch->signatures()->count());
    }

    public function test_http_sign_wrong_password_blocked(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $this->makeReview($batch, $qa);

        $response = $this->actingAs($qa)->post(route('batches.sign', $batch), [
            'purpose' => 'اعتماد',
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHas('error', 'كلمة المرور غير صحيحة');
        $this->assertSame(0, $batch->signatures()->count());
    }

    public function test_operator_cannot_access_sign_route(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->makeBatch($operator, Batch::STATUS_QA_REVIEW);

        $response = $this->actingAs($operator)->post(route('batches.sign', $batch), [
            'purpose' => 'اعتماد',
            'password' => 'password',
        ]);

        $response->assertForbidden();
        $this->assertSame(0, $batch->signatures()->count());
    }

    public function test_admin_cannot_create_signature(): void
    {
        $admin = $this->user('admin@ebr.local');
        $batch = $this->makeBatch($admin, Batch::STATUS_QA_REVIEW);

        $response = $this->actingAs($admin)->post(route('batches.sign', $batch), [
            'purpose' => 'اعتماد',
            'password' => 'password',
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->signatures()->count());
    }

    // ------------------------------------------------------------------
    // HTTP: batch closure via transition
    // ------------------------------------------------------------------

    public function test_batch_closure_signature_created_on_transition(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_APPROVED);
        ElectronicSignature::create([
            'user_id' => $qa->id,
            'batch_id' => $batch->id,
            'signature_type' => ElectronicSignature::TYPE_APPROVAL,
            'name' => $qa->name,
            'purpose' => 'اعتماد سابق',
            'signed_at' => now(),
            'signable_type' => BatchReview::class,
            'signable_id' => null,
        ]);

        $response = $this->actingAs($qa)->post(route('batches.transition', $batch), [
            'to' => Batch::STATUS_CLOSED,
            'password' => 'password',
        ]);

        $response->assertSessionHas('success');
        $this->assertSame(Batch::STATUS_CLOSED, $batch->fresh()->status);
        $this->assertDatabaseHas('electronic_signatures', [
            'batch_id' => $batch->id,
            'signature_type' => ElectronicSignature::TYPE_BATCH_CLOSURE,
            'signable_type' => Batch::class,
            'signable_id' => $batch->id,
        ]);
        $this->assertDatabaseHas('audit_trails', ['action' => 'sign']);
    }

    public function test_transition_to_closed_requires_password(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_APPROVED);
        ElectronicSignature::create([
            'user_id' => $qa->id,
            'batch_id' => $batch->id,
            'signature_type' => ElectronicSignature::TYPE_APPROVAL,
            'name' => $qa->name,
            'purpose' => 'اعتماد سابق',
            'signed_at' => now(),
            'signable_type' => BatchReview::class,
            'signable_id' => null,
        ]);

        $response = $this->actingAs($qa)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_CLOSED]);

        $response->assertSessionHasErrors('password');
        $this->assertSame(Batch::STATUS_APPROVED, $batch->fresh()->status);
    }

    public function test_transition_to_closed_with_wrong_password_blocked(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_APPROVED);

        $response = $this->actingAs($qa)->post(route('batches.transition', $batch), [
            'to' => Batch::STATUS_CLOSED,
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_APPROVED, $batch->fresh()->status);
        $this->assertDatabaseMissing('electronic_signatures', ['batch_id' => $batch->id, 'signature_type' => ElectronicSignature::TYPE_BATCH_CLOSURE]);
    }

    // ------------------------------------------------------------------
    // HTTP: deviation closure signature
    // ------------------------------------------------------------------

    public function test_deviation_close_via_http_creates_closure_signature(): void
    {
        $qa = $this->user('qa@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->makeBatch($operator, Batch::STATUS_IN_PROGRESS);
        $deviation = $this->makeReviewedDeviation($batch, $operator, $qa);

        $response = $this->actingAs($qa)->post(route('deviations.close', $deviation), ['password' => 'password']);

        $response->assertSessionHas('success');
        $this->assertSame(Deviation::STATUS_CLOSED, $deviation->fresh()->status);
        $this->assertDatabaseHas('electronic_signatures', [
            'batch_id' => $batch->id,
            'signature_type' => ElectronicSignature::TYPE_DEVIATION_CLOSURE,
            'signable_type' => Deviation::class,
            'signable_id' => $deviation->id,
        ]);
    }

    public function test_deviation_close_with_wrong_password_rolls_back(): void
    {
        $qa = $this->user('qa@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->makeBatch($operator, Batch::STATUS_IN_PROGRESS);
        $deviation = $this->makeReviewedDeviation($batch, $operator, $qa);

        $response = $this->actingAs($qa)->post(route('deviations.close', $deviation), ['password' => 'wrong-password']);

        $response->assertSessionHas('error', 'كلمة المرور غير صحيحة');
        $this->assertSame(Deviation::STATUS_REVIEWED, $deviation->fresh()->status);
        $this->assertSame(0, ElectronicSignature::where('batch_id', $batch->id)->count());
    }

    public function test_deviation_close_without_batch_context_closes_unsigned(): void
    {
        $qa = $this->user('qa@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-SIG-'.uniqid(),
            'batch_id' => null,
            'title' => 'انحراف خارج سجل',
            'description' => 'وصف',
            'severity' => 'minor',
            'status' => Deviation::STATUS_REVIEWED,
            'reported_by' => $operator->id,
            'reported_at' => now(),
            'investigation_notes' => 'السبب معروف',
            'resolution_notes' => 'تمت المعالجة',
            'resolved_by' => $operator->id,
            'resolved_at' => now(),
            'reviewed_by' => $qa->id,
            'reviewed_at' => now(),
            'review_notes' => 'مقبول',
        ]);

        $response = $this->actingAs($qa)->post(route('deviations.close', $deviation), ['password' => 'password']);

        $response->assertSessionHas('success');
        $this->assertSame(Deviation::STATUS_CLOSED, $deviation->fresh()->status);
        $this->assertSame(0, ElectronicSignature::count());
    }

    // ------------------------------------------------------------------
    // P9.5 — contextual database uniqueness
    // ------------------------------------------------------------------

    public function test_same_qa_can_close_two_deviations_in_same_batch(): void
    {
        $qa = $this->user('qa@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->makeBatch($operator, Batch::STATUS_IN_PROGRESS);
        $deviationA = $this->makeReviewedDeviation($batch, $operator, $qa);
        $deviationB = $this->makeReviewedDeviation($batch, $operator, $qa);

        $responseA = $this->actingAs($qa)->post(route('deviations.close', $deviationA), ['password' => 'password']);
        $responseB = $this->actingAs($qa)->post(route('deviations.close', $deviationB), ['password' => 'password']);

        $responseA->assertSessionHas('success');
        $responseB->assertSessionHas('success');
        $this->assertSame(Deviation::STATUS_CLOSED, $deviationA->fresh()->status);
        $this->assertSame(Deviation::STATUS_CLOSED, $deviationB->fresh()->status);
        $this->assertSame(2, ElectronicSignature::where('batch_id', $batch->id)
            ->where('signature_type', ElectronicSignature::TYPE_DEVIATION_CLOSURE)
            ->count());
        $this->assertDatabaseHas('electronic_signatures', ['signable_type' => Deviation::class, 'signable_id' => $deviationA->id]);
        $this->assertDatabaseHas('electronic_signatures', ['signable_type' => Deviation::class, 'signable_id' => $deviationB->id]);
    }

    public function test_same_qa_cannot_sign_same_deviation_twice(): void
    {
        $qa = $this->user('qa@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->makeBatch($operator, Batch::STATUS_IN_PROGRESS);
        $deviation = $this->makeReviewedDeviation($batch, $operator, $qa);

        $this->signatures->create(ElectronicSignature::TYPE_DEVIATION_CLOSURE, $deviation, $batch, $qa, 'password');

        $this->expectException(DuplicateSignatureException::class);
        $this->signatures->create(ElectronicSignature::TYPE_DEVIATION_CLOSURE, $deviation, $batch, $qa, 'password');
    }

    public function test_same_user_cannot_duplicate_signature_for_same_step_execution(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->makeBatch($operator, Batch::STATUS_IN_PROGRESS);
        $step = WorkflowStep::create([
            'batch_id' => $batch->id,
            'step_number' => 1,
            'name' => 'خطوة التحضير',
            'status' => WorkflowStep::STATUS_COMPLETED,
        ]);
        $execution = BatchStepExecution::create([
            'batch_id' => $batch->id,
            'workflow_step_id' => $step->id,
            'executed_by' => $operator->id,
            'started_at' => now(),
            'completed_at' => now(),
            'actual_value' => 5,
            'validation_status' => BatchStepExecution::VALIDATION_WITHIN,
        ]);

        $this->signatures->create(ElectronicSignature::TYPE_EXECUTION, $execution, $batch, $operator, 'password');

        $this->expectException(DuplicateSignatureException::class);
        $this->signatures->create(ElectronicSignature::TYPE_EXECUTION, $execution, $batch, $operator, 'password');
    }

    public function test_same_qc_cannot_sign_same_qc_result_twice(): void
    {
        $qc = $this->user('qc@ebr.local');
        $batch = $this->makeBatch($qc, Batch::STATUS_QC);
        $result = $this->makeQcResult($batch, $qc);

        $this->signatures->create(ElectronicSignature::TYPE_QC, $result, $batch, $qc, 'password');

        $this->expectException(DuplicateSignatureException::class);
        $this->signatures->create(ElectronicSignature::TYPE_QC, $result, $batch, $qc, 'password');
    }

    public function test_different_qas_may_sign_same_approval_context(): void
    {
        $qa = $this->user('qa@ebr.local');
        $qa2 = User::create([
            'name' => 'QA ثانٍ',
            'email' => 'qa2@ebr.local',
            'password' => 'password',
            'role_id' => Role::where('name', 'qa')->first()->id,
            'is_active' => true,
        ]);
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $review = $this->makeReview($batch, $qa);

        $signatureA = $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $review, $batch, $qa, 'password');
        $signatureB = $this->signatures->create(ElectronicSignature::TYPE_APPROVAL, $review, $batch, $qa2, 'password');

        $this->assertNotSame($signatureA->id, $signatureB->id);
        $this->assertSame(2, $batch->signatures()->count());
    }

    public function test_database_unique_index_enforces_contextual_uniqueness(): void
    {
        $qa = $this->user('qa@ebr.local');
        $batch = $this->makeBatch($qa, Batch::STATUS_QA_REVIEW);
        $review = $this->makeReview($batch, $qa);

        $payload = [
            'user_id' => $qa->id,
            'batch_id' => $batch->id,
            'signature_type' => ElectronicSignature::TYPE_APPROVAL,
            'name' => $qa->name,
            'purpose' => 'اعتماد',
            'signed_at' => now(),
            'signable_type' => BatchReview::class,
            'signable_id' => $review->id,
        ];
        ElectronicSignature::create($payload);

        $duplicateRejected = false;
        try {
            ElectronicSignature::create(array_merge($payload, ['purpose' => 'اعتماد مكرر']));
        } catch (QueryException $e) {
            $duplicateRejected = $e->getCode() === '23000';
        }

        $this->assertTrue($duplicateRejected, 'The contextual unique index should reject a duplicate signable context at the database level.');
        $this->assertSame(1, ElectronicSignature::where('batch_id', $batch->id)->count());
    }
}
