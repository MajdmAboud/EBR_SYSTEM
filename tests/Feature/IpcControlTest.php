<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\IpcControl;
use App\Models\Product;
use App\Models\QcResult;
use App\Models\User;
use App\Models\WorkflowStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class IpcControlTest extends TestCase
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

    private function startBatch(User $user): Batch
    {
        $batch = $this->createBatch($user);
        $this->actingAs($user)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_IN_PROGRESS]);

        return $batch;
    }

    private function step(Batch $batch, int $number): WorkflowStep
    {
        return $batch->workflowSteps()->where('step_number', $number)->firstOrFail();
    }

    private function record(User $user, Batch $batch, array $payload): TestResponse
    {
        return $this->actingAs($user)->post(route('batches.ipc.store', $batch), $payload);
    }

    private function recordAllRequired(User $user, Batch $batch, ?string $failParameter = null): void
    {
        foreach ($batch->workflowSteps as $step) {
            foreach ($step->ipc_requirements ?? [] as $req) {
                $value = ($req['min_value'] + $req['max_value']) / 2;
                if ($failParameter !== null && $req['parameter'] === $failParameter) {
                    $value = $req['max_value'] + 1;
                }
                $this->record($user, $batch, [
                    'workflow_step_id' => $step->id,
                    'parameter' => $req['parameter'],
                    'actual_value' => $value,
                ]);
            }
        }
    }

    public function test_batch_creation_populates_default_ipc_requirements(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->createBatch($operator);

        $this->assertNotEmpty($this->step($batch, 1)->ipc_requirements);
        $this->assertNotEmpty($this->step($batch, 2)->ipc_requirements);
        $this->assertNotEmpty($this->step($batch, 3)->ipc_requirements);
        $this->assertSame([], $this->step($batch, 4)->ipc_requirements ?? []);
        $this->assertSame([], $this->step($batch, 5)->ipc_requirements ?? []);
    }

    public function test_operator_records_ipc_within_range_and_gets_pass(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        $response = $this->record($operator, $batch, [
            'workflow_step_id' => $step->id,
            'parameter' => 'درجة حرارة الخلط',
            'actual_value' => 25,
        ]);

        $response->assertRedirect();
        $ipc = $batch->ipcControls()->where('workflow_step_id', $step->id)->where('parameter', 'درجة حرارة الخلط')->first();
        $this->assertNotNull($ipc);
        $this->assertSame(IpcControl::RESULT_PASS, $ipc->result);
        $this->assertSame($batch->id, $ipc->batch_id);
        $this->assertSame($step->id, $ipc->workflow_step_id);
        $this->assertSame($operator->id, $ipc->performed_by);
        $this->assertSame(20.0, (float) $ipc->min_value);
        $this->assertSame(30.0, (float) $ipc->max_value);
        $this->assertSame(25.0, (float) $ipc->actual_value);
        $this->assertNotNull($ipc->performed_at);
        $this->assertSame($operator->id, $ipc->fresh()->performer->id);
    }

    public function test_actual_value_out_of_range_marks_fail(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        $response = $this->record($operator, $batch, [
            'workflow_step_id' => $step->id,
            'parameter' => 'درجة حرارة الخلط',
            'actual_value' => 35,
        ]);

        $response->assertRedirect();
        $ipc = $batch->ipcControls()->where('workflow_step_id', $step->id)->where('parameter', 'درجة حرارة الخلط')->first();
        $this->assertSame(IpcControl::RESULT_FAIL, $ipc->result);
    }

    public function test_forged_result_pass_is_overridden_server_side(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        $response = $this->record($operator, $batch, [
            'workflow_step_id' => $step->id,
            'parameter' => 'درجة حرارة الخلط',
            'actual_value' => 35,
            'result' => IpcControl::RESULT_PASS,
        ]);

        $response->assertRedirect();
        $ipc = $batch->ipcControls()->where('workflow_step_id', $step->id)->where('parameter', 'درجة حرارة الخلط')->first();
        $this->assertSame(IpcControl::RESULT_FAIL, $ipc->result);
    }

    public function test_parameter_must_be_required_by_selected_step(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        $response = $this->record($operator, $batch, [
            'workflow_step_id' => $step->id,
            'parameter' => 'معلمة غير معروفة',
            'actual_value' => 25,
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->ipcControls()->count());
    }

    public function test_ipc_step_must_belong_to_batch(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batchA = $this->startBatch($operator);
        $batchB = $this->startBatch($operator);
        $stepFromB = $this->step($batchB, 1);

        $response = $this->record($operator, $batchA, [
            'workflow_step_id' => $stepFromB->id,
            'parameter' => 'درجة حرارة الخلط',
            'actual_value' => 25,
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, $batchA->ipcControls()->count());
    }

    public function test_actual_value_required_when_range_defined(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        $response = $this->record($operator, $batch, [
            'workflow_step_id' => $step->id,
            'parameter' => 'درجة حرارة الخلط',
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->ipcControls()->count());
    }

    public function test_ipc_cannot_be_recorded_outside_in_progress(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->createBatch($operator);
        $step = $this->step($batch, 1);

        $response = $this->record($operator, $batch, [
            'workflow_step_id' => $step->id,
            'parameter' => 'درجة حرارة الخلط',
            'actual_value' => 25,
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, $batch->ipcControls()->count());
    }

    public function test_ipc_fail_does_not_create_deviation_automatically(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        $this->record($operator, $batch, [
            'workflow_step_id' => $step->id,
            'parameter' => 'درجة حرارة الخلط',
            'actual_value' => 35,
        ]);

        $this->assertSame(0, $batch->deviations()->count());
    }

    public function test_ipc_audit_recorded_with_result_and_user(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        $this->record($operator, $batch, [
            'workflow_step_id' => $step->id,
            'parameter' => 'زمن الخلط (دقيقة)',
            'actual_value' => 20,
        ]);

        $ipc = $batch->ipcControls()->where('parameter', 'زمن الخلط (دقيقة)')->first();
        $this->assertDatabaseHas('audit_trails', [
            'entity_type' => IpcControl::class,
            'entity_id' => $ipc->id,
            'action' => 'ipc_record',
            'user_id' => $operator->id,
        ]);
        $this->assertDatabaseHas('audit_trails', [
            'entity_type' => IpcControl::class,
            'entity_id' => $ipc->id,
            'description' => 'تسجيل ضابط أثناء التشغيل (IPC): زمن الخلط (دقيقة) — النتيجة: ناجح — خطوة: خلط المواد الخام',
        ]);
    }

    public function test_missing_required_ipc_blocks_transition_to_qa(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->createBatch($operator);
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

        $response = $this->actingAs($qc)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QA_REVIEW]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_QC, $batch->fresh()->status);
    }

    public function test_ipc_fail_blocks_transition_to_qa(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->startBatch($operator);
        $this->recordAllRequired($operator, $batch, 'درجة حرارة الخلط');

        $this->assertTrue($batch->ipcControls()->where('result', IpcControl::RESULT_FAIL)->exists());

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

        $response = $this->actingAs($qc)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QA_REVIEW]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_QC, $batch->fresh()->status);
    }

    public function test_all_required_ipcs_pass_allows_transition_to_qa(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->startBatch($operator);
        $this->recordAllRequired($operator, $batch);

        $this->assertSame(4, $batch->ipcControls()->count());
        $this->assertSame(0, $batch->ipcControls()->where('result', IpcControl::RESULT_FAIL)->count());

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

        $response = $this->actingAs($qc)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QA_REVIEW]);
        $response->assertSessionMissing('error');
        $this->assertSame(Batch::STATUS_QA_REVIEW, $batch->fresh()->status);
    }

    public function test_batch_level_ipc_fail_blocks_transition_to_qa(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $batch = $this->startBatch($operator);
        $this->recordAllRequired($operator, $batch);

        $this->record($operator, $batch, [
            'workflow_step_id' => null,
            'parameter' => 'ضغط داخل الخط (بار)',
            'min_value' => 1,
            'max_value' => 2,
            'actual_value' => 5,
        ]);
        $this->assertTrue($batch->ipcControls()->where('result', IpcControl::RESULT_FAIL)->exists());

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

        $response = $this->actingAs($qc)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QA_REVIEW]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_QC, $batch->fresh()->status);
    }

    public function test_batch_level_ipc_without_limits_is_pass(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);

        $response = $this->record($operator, $batch, [
            'workflow_step_id' => null,
            'parameter' => 'ملاحظة تشغيلية',
            'actual_value' => 1,
        ]);

        $response->assertRedirect();
        $ipc = $batch->ipcControls()->where('parameter', 'ملاحظة تشغيلية')->first();
        $this->assertSame(IpcControl::RESULT_PASS, $ipc->result);
        $this->assertNull($ipc->workflow_step_id);
    }

    public function test_user_without_ipc_manage_permission_cannot_record(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        $response = $this->record($qa, $batch, [
            'workflow_step_id' => $step->id,
            'parameter' => 'درجة حرارة الخلط',
            'actual_value' => 25,
        ]);

        $response->assertForbidden();
        $this->assertSame(0, $batch->ipcControls()->count());
    }

    public function test_guest_cannot_record_ipc(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        auth()->logout();

        $response = $this->post(route('batches.ipc.store', $batch), [
            'workflow_step_id' => $step->id,
            'parameter' => 'درجة حرارة الخلط',
            'actual_value' => 25,
        ]);
        $response->assertRedirect(route('login'));
        $this->assertSame(0, $batch->ipcControls()->count());
    }
}
