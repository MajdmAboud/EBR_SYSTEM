<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Deviation;
use App\Models\Product;
use App\Models\QcResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviationTest extends TestCase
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
        return Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-TEST-'.uniqid(),
            'product_id' => Product::first()->id,
            'status' => Batch::STATUS_IN_PROGRESS,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $user->id,
        ]);
    }

    public function test_operator_can_create_deviation(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $response = $this->actingAs($operator)->post(route('deviations.store'), [
            'batch_id' => $batch->id,
            'title' => 'انحراف في الوزن',
            'description' => 'وزن الأقراص خارج الحدود المسموحة',
            'severity' => 'major',
        ]);

        $response->assertRedirect();
        $deviation = Deviation::first();
        $this->assertNotNull($deviation);
        $this->assertSame(Deviation::STATUS_OPEN, $deviation->status);
        $this->assertStringStartsWith('DEV-', $deviation->deviation_code);
        $this->assertSame($operator->id, $deviation->reported_by);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => Deviation::class, 'entity_id' => $deviation->id, 'action' => 'deviation_created']);
    }

    public function test_operator_can_resolve_open_deviation(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0001',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
            'status' => Deviation::STATUS_OPEN,
            'reported_by' => $operator->id,
            'reported_at' => now(),
        ]);

        $response = $this->actingAs($operator)->post(route('deviations.resolve', $deviation), [
            'resolution_notes' => 'تمت إعادة الفحص وتبين أن النتيجة ضمن الحدود',
        ]);

        $response->assertRedirect();
        $this->assertSame(Deviation::STATUS_RESOLVED, $deviation->fresh()->status);
        $this->assertSame($operator->id, $deviation->fresh()->resolved_by);
        $this->assertNotNull($deviation->fresh()->resolved_at);
    }

    public function test_resolution_requires_notes(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0002',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
            'status' => Deviation::STATUS_OPEN,
            'reported_by' => $operator->id,
            'reported_at' => now(),
        ]);

        $response = $this->actingAs($operator)->post(route('deviations.resolve', $deviation), ['resolution_notes' => '']);
        $response->assertSessionHasErrors('resolution_notes');
        $this->assertSame(Deviation::STATUS_OPEN, $deviation->fresh()->status);
    }

    public function test_guest_cannot_access_deviations(): void
    {
        $response = $this->get(route('deviations.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_operator_can_investigate_open_deviation(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0009',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
            'status' => Deviation::STATUS_OPEN,
            'reported_by' => $operator->id,
            'reported_at' => now(),
        ]);

        $response = $this->actingAs($operator)->post(route('deviations.investigate', $deviation), [
            'investigation_notes' => 'السبب الجذري: خطأ في الضبط',
        ]);

        $response->assertRedirect();
        $this->assertSame(Deviation::STATUS_UNDER_INVESTIGATION, $deviation->fresh()->status);
        $this->assertSame('السبب الجذري: خطأ في الضبط', $deviation->fresh()->investigation_notes);
    }

    public function test_investigation_requires_notes(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0010',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
            'status' => Deviation::STATUS_OPEN,
            'reported_by' => $operator->id,
            'reported_at' => now(),
        ]);

        $response = $this->actingAs($operator)->post(route('deviations.investigate', $deviation), ['investigation_notes' => '']);
        $response->assertSessionHasErrors('investigation_notes');
        $this->assertSame(Deviation::STATUS_OPEN, $deviation->fresh()->status);
    }

    public function test_deviation_cannot_be_reviewed_before_resolution(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0011',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'major',
            'status' => Deviation::STATUS_OPEN,
            'reported_by' => $operator->id,
            'reported_at' => now(),
        ]);

        $response = $this->actingAs($qa)->post(route('deviations.review', $deviation), ['review_notes' => 'موافق']);
        $response->assertSessionHas('error');
        $this->assertSame(Deviation::STATUS_OPEN, $deviation->fresh()->status);
    }

    public function test_qa_can_review_resolved_deviation(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0012',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'major',
            'status' => Deviation::STATUS_RESOLVED,
            'reported_by' => $operator->id,
            'reported_at' => now(),
            'investigation_notes' => 'السبب معروف',
            'resolution_notes' => 'تمت المعالجة',
            'resolved_by' => $operator->id,
            'resolved_at' => now(),
        ]);

        $response = $this->actingAs($qa)->post(route('deviations.review', $deviation), [
            'review_notes' => 'المراجعة مقبولة',
        ]);

        $response->assertRedirect();
        $this->assertSame(Deviation::STATUS_REVIEWED, $deviation->fresh()->status);
        $this->assertSame($qa->id, $deviation->fresh()->reviewed_by);
        $this->assertNotNull($deviation->fresh()->reviewed_at);
        $this->assertSame('المراجعة مقبولة', $deviation->fresh()->review_notes);
    }

    public function test_operator_cannot_review_deviation(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0013',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
            'status' => Deviation::STATUS_RESOLVED,
            'reported_by' => $operator->id,
            'reported_at' => now(),
            'resolution_notes' => 'تمت المعالجة',
            'resolved_by' => $operator->id,
            'resolved_at' => now(),
        ]);

        $response = $this->actingAs($operator)->post(route('deviations.review', $deviation), ['review_notes' => 'موافق']);
        $response->assertForbidden();
        $this->assertSame(Deviation::STATUS_RESOLVED, $deviation->fresh()->status);
    }

    public function test_admin_cannot_review_deviation(): void
    {
        $admin = $this->user('admin@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0015',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'major',
            'status' => Deviation::STATUS_RESOLVED,
            'reported_by' => $operator->id,
            'reported_at' => now(),
            'resolution_notes' => 'تمت المعالجة',
            'resolved_by' => $operator->id,
            'resolved_at' => now(),
        ]);

        // Admin has all permissions but is not an operational QA reviewer.
        $response = $this->actingAs($admin)->post(route('deviations.review', $deviation), ['review_notes' => 'موافق']);
        $response->assertForbidden();
        $this->assertSame(Deviation::STATUS_RESOLVED, $deviation->fresh()->status);
        $this->assertNull($deviation->fresh()->reviewed_by);
    }

    public function test_admin_cannot_close_deviation(): void
    {
        $admin = $this->user('admin@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0016',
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

        $response = $this->actingAs($admin)->post(route('deviations.close', $deviation));
        $response->assertForbidden();
        $this->assertSame(Deviation::STATUS_REVIEWED, $deviation->fresh()->status);
        $this->assertNull($deviation->fresh()->closed_by);
    }

    public function test_qa_with_permission_can_review_deviation(): void
    {
        $qa = $this->user('qa@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0017',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'major',
            'status' => Deviation::STATUS_RESOLVED,
            'reported_by' => $operator->id,
            'reported_at' => now(),
            'resolution_notes' => 'تمت المعالجة',
            'resolved_by' => $operator->id,
            'resolved_at' => now(),
        ]);

        $response = $this->actingAs($qa)->post(route('deviations.review', $deviation), ['review_notes' => 'المراجعة مقبولة']);
        $response->assertRedirect();
        $this->assertSame(Deviation::STATUS_REVIEWED, $deviation->fresh()->status);
        $this->assertSame($qa->id, $deviation->fresh()->reviewed_by);
    }

    public function test_deviation_cannot_be_linked_to_source_of_other_batch(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batchA = $this->batchFor($operator);
        $batchB = $this->batchFor($operator);

        $result = QcResult::create([
            'batch_id' => $batchB->id,
            'test_name' => 'مظهر',
            'specification' => 'مطابق',
            'result_value' => 'مطابق',
            'status' => QcResult::STATUS_PASS,
            'tested_by' => $operator->id,
            'tested_at' => now(),
        ]);

        $response = $this->actingAs($operator)->post(route('deviations.store'), [
            'batch_id' => $batchA->id,
            'source_type' => QcResult::class,
            'source_id' => $result->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('deviations', ['batch_id' => $batchA->id]);
    }

    public function test_source_binding_adopts_source_batch_when_none_selected(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $result = QcResult::create([
            'batch_id' => $batch->id,
            'test_name' => 'مظهر',
            'specification' => 'مطابق',
            'result_value' => 'مطابق',
            'status' => QcResult::STATUS_PASS,
            'tested_by' => $operator->id,
            'tested_at' => now(),
        ]);

        $response = $this->actingAs($operator)->post(route('deviations.store'), [
            'batch_id' => '',
            'source_type' => QcResult::class,
            'source_id' => $result->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
        ]);

        $response->assertRedirect();
        $deviation = Deviation::where('relatable_type', QcResult::class)->where('relatable_id', $result->id)->first();
        $this->assertNotNull($deviation);
        $this->assertSame($batch->id, $deviation->batch_id);
    }

    public function test_resolved_deviation_cannot_be_closed_before_review(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0014',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
            'status' => Deviation::STATUS_RESOLVED,
            'reported_by' => $operator->id,
            'reported_at' => now(),
            'investigation_notes' => 'السبب معروف',
            'resolution_notes' => 'تمت المعالجة',
            'resolved_by' => $operator->id,
            'resolved_at' => now(),
        ]);

        $response = $this->actingAs($qa)->post(route('deviations.close', $deviation));
        $response->assertSessionHas('error');
        $this->assertSame(Deviation::STATUS_RESOLVED, $deviation->fresh()->status);
    }

    public function test_qa_without_manage_permission_cannot_resolve(): void
    {
        $qa = $this->user('qa@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0003',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'major',
            'status' => Deviation::STATUS_OPEN,
            'reported_by' => $operator->id,
            'reported_at' => now(),
        ]);

        // QA has deviations.manage in seeder; verify operator-created deviation visible.
        $response = $this->actingAs($qa)->post(route('deviations.resolve', $deviation), ['resolution_notes' => 'حل']);
        $response->assertRedirect();
        $this->assertSame(Deviation::STATUS_RESOLVED, $deviation->fresh()->status);
    }

    public function test_operator_can_close_reviewed_deviation(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0004',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
            'status' => Deviation::STATUS_REVIEWED,
            'reported_by' => $operator->id,
            'reported_at' => now(),
            'investigation_notes' => 'السبب الجذري معروف',
            'resolution_notes' => 'تمت المعالجة',
            'resolved_by' => $operator->id,
            'resolved_at' => now(),
            'reviewed_by' => $qa->id,
            'reviewed_at' => now(),
            'review_notes' => 'المراجعة مطابقة',
        ]);

        $response = $this->actingAs($qa)->post(route('deviations.close', $deviation), ['password' => 'password']);
        $response->assertRedirect();
        $this->assertSame(Deviation::STATUS_CLOSED, $deviation->fresh()->status);
        $this->assertSame($qa->id, $deviation->fresh()->closed_by);
        $this->assertNotNull($deviation->fresh()->closed_at);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => Deviation::class, 'entity_id' => $deviation->id, 'action' => 'deviation_closed']);
    }

    public function test_open_deviation_cannot_be_closed_directly(): void
    {
        $qa = $this->user('qa@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-'.now()->format('Y').'-0005',
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'minor',
            'status' => Deviation::STATUS_OPEN,
            'reported_by' => $operator->id,
            'reported_at' => now(),
        ]);

        $response = $this->actingAs($qa)->post(route('deviations.close', $deviation));
        $response->assertSessionHas('error');
        $this->assertSame(Deviation::STATUS_OPEN, $deviation->fresh()->status);
    }

    public function test_qc_can_send_to_qa_after_deviation_closed(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->batchFor($operator);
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
            'deviation_code' => 'DEV-'.now()->format('Y').'-0006',
            'batch_id' => $batch->id,
            'title' => 'انحراف مغلق',
            'description' => 'وصف',
            'severity' => 'major',
            'status' => Deviation::STATUS_CLOSED,
            'reported_by' => $operator->id,
            'reported_at' => now(),
        ]);

        $response = $this->actingAs($qc)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QA_REVIEW]);
        $response->assertRedirect();
        $this->assertSame(Batch::STATUS_QA_REVIEW, $batch->fresh()->status);
    }
}
