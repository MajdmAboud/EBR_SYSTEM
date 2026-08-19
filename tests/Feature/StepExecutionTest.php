<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\BatchStepExecution;
use App\Models\Equipment;
use App\Models\LineClearance;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\User;
use App\Models\WorkflowStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StepExecutionTest extends TestCase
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

    private function allKeys(): array
    {
        return array_column(LineClearance::defaultChecklist(), 'key');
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

    private function execute(Batch $batch, WorkflowStep $step, array $payload = []): TestResponse
    {
        return $this->post(route('batches.steps.execute', [$batch, $step]), array_merge([
            'input_quantity' => 100,
            'output_quantity' => 100,
            'duration_minutes' => 30,
        ], $payload));
    }

    private function prepareFull(Batch $batch, User $operator, User $qa): void
    {
        $rm = RawMaterial::where('code', 'RM-001')->firstOrFail();
        $eq = Equipment::where('code', 'EQ-001')->firstOrFail();

        $this->actingAs($operator)->post(route('batches.materials.store', $batch), [
            'raw_material_id' => $rm->id, 'theoretical_quantity' => 100, 'tolerance' => 2, 'unit' => 'kg', 'lot_number' => $rm->lot_number,
        ]);
        $material = $batch->materials()->first();
        $this->actingAs($operator)->post(route('batches.materials.verify', [$batch, $material]), ['lot_number' => $rm->lot_number]);

        $this->actingAs($operator)->post(route('batches.equipment.store', $batch), ['equipment_id' => $eq->id]);
        $batchEquipment = $batch->equipment()->first();
        $this->actingAs($operator)->post(route('batches.equipment.verify', [$batch, $batchEquipment]));

        $this->actingAs($operator)->post(route('batches.line-clearance.confirm', $batch), ['items' => $this->allKeys()]);
        $this->actingAs($qa)->post(route('batches.line-clearance.verify', $batch), ['remarks' => 'الخط جاهز']);
    }

    public function test_operator_can_execute_step_within_range_and_creates_execution(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);
        $step->update(['acceptance_min' => 95, 'acceptance_max' => 105]);

        $response = $this->actingAs($operator)->execute($batch, $step, ['actual_value' => 100]);

        $response->assertRedirect();
        $execution = BatchStepExecution::where('batch_id', $batch->id)->where('workflow_step_id', $step->id)->first();
        $this->assertNotNull($execution);
        $this->assertSame(BatchStepExecution::VALIDATION_WITHIN, $execution->validation_status);
        $this->assertSame($operator->id, $execution->executed_by);
        $this->assertSame('100.000', (string) $execution->actual_value);
        $this->assertNotNull($execution->started_at);
        $this->assertNotNull($execution->completed_at);
        $this->assertSame(WorkflowStep::STATUS_COMPLETED, $step->fresh()->status);
        $this->assertSame($operator->id, $step->fresh()->performed_by);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => BatchStepExecution::class, 'entity_id' => $execution->id, 'action' => 'step_execute']);
    }

    public function test_step_without_acceptance_range_is_within(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        $response = $this->actingAs($operator)->execute($batch, $step, ['actual_value' => 50]);

        $response->assertRedirect();
        $execution = $step->executions()->first();
        $this->assertSame(BatchStepExecution::VALIDATION_WITHIN, $execution->validation_status);
        $this->assertSame(WorkflowStep::STATUS_COMPLETED, $step->fresh()->status);
    }

    public function test_steps_must_be_executed_in_sequence(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step1 = $this->step($batch, 1);
        $step2 = $this->step($batch, 2);
        $step3 = $this->step($batch, 3);

        $response = $this->actingAs($operator)->execute($batch, $step3);
        $response->assertSessionHas('error');
        $this->assertSame(0, $step3->executions()->count());

        $this->actingAs($operator)->execute($batch, $step1);
        $this->assertSame(1, $step1->executions()->count());

        $response = $this->actingAs($operator)->execute($batch, $step2);
        $response->assertRedirect();
        $this->assertSame(1, $step2->executions()->count());
    }

    public function test_execution_requires_batch_in_progress(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->createBatch($operator);
        $step = $this->step($batch, 1);

        $response = $this->actingAs($operator)->execute($batch, $step);

        $response->assertSessionHas('error');
        $this->assertSame(0, $step->executions()->count());
    }

    public function test_validation_oos_below_minimum_blocks_step(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);
        $step->update(['acceptance_min' => 95, 'acceptance_max' => 105]);

        $response = $this->actingAs($operator)->execute($batch, $step, ['actual_value' => 94]);

        $response->assertSessionHas('error');
        $execution = $step->executions()->first();
        $this->assertNotNull($execution);
        $this->assertSame(BatchStepExecution::VALIDATION_OOS, $execution->validation_status);
        $this->assertSame(WorkflowStep::STATUS_PENDING, $step->fresh()->status);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => BatchStepExecution::class, 'entity_id' => $execution->id, 'action' => 'step_oos']);
    }

    public function test_validation_oos_above_maximum(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);
        $step->update(['acceptance_min' => 95, 'acceptance_max' => 105]);

        $response = $this->actingAs($operator)->execute($batch, $step, ['actual_value' => 106]);

        $response->assertSessionHas('error');
        $this->assertSame(BatchStepExecution::VALIDATION_OOS, $step->executions()->first()->validation_status);
        $this->assertSame(WorkflowStep::STATUS_PENDING, $step->fresh()->status);
    }

    public function test_validation_status_cannot_be_forged(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);
        $step->update(['acceptance_min' => 95, 'acceptance_max' => 105]);

        $response = $this->actingAs($operator)->execute($batch, $step, [
            'actual_value' => 106,
            'validation_status' => BatchStepExecution::VALIDATION_WITHIN,
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(BatchStepExecution::VALIDATION_OOS, $step->executions()->first()->validation_status);
        $this->assertSame(WorkflowStep::STATUS_PENDING, $step->fresh()->status);
    }

    public function test_actual_value_required_when_acceptance_range_defined(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);
        $step->update(['acceptance_min' => 95, 'acceptance_max' => 105]);

        $response = $this->actingAs($operator)->execute($batch, $step);

        $response->assertSessionHas('error');
        $this->assertSame(0, $step->executions()->count());
    }

    public function test_oos_execution_does_not_create_deviation(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);
        $step->update(['acceptance_min' => 95, 'acceptance_max' => 105]);

        $this->actingAs($operator)->execute($batch, $step, ['actual_value' => 90]);

        $this->assertSame(0, $batch->deviations()->count());
    }

    public function test_oos_execution_blocks_transition_to_qc(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->startBatch($operator);
        $this->prepareFull($batch, $operator, $qa);

        $step1 = $this->step($batch, 1);
        $step1->update(['acceptance_min' => 95, 'acceptance_max' => 105]);
        $this->actingAs($operator)->execute($batch, $step1, ['actual_value' => 90]);

        $this->assertSame(BatchStepExecution::VALIDATION_OOS, $step1->executions()->first()->validation_status);

        $response = $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_IN_PROGRESS, $batch->fresh()->status);
    }

    public function test_equipment_must_be_bound_to_batch(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);
        $eq = Equipment::where('code', 'EQ-002')->firstOrFail();

        $response = $this->actingAs($operator)->execute($batch, $step, ['equipment_id' => $eq->id]);

        $response->assertSessionHas('error');
        $this->assertSame(0, $step->executions()->count());
    }

    public function test_equipment_must_be_verified_for_batch(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);
        $eq = Equipment::where('code', 'EQ-001')->firstOrFail();

        $this->actingAs($operator)->post(route('batches.equipment.store', $batch), ['equipment_id' => $eq->id]);

        $response = $this->actingAs($operator)->execute($batch, $step, ['equipment_id' => $eq->id]);
        $response->assertSessionHas('error');
        $this->assertSame(0, $step->executions()->count());

        $batchEquipment = $batch->equipment()->first();
        $this->actingAs($operator)->post(route('batches.equipment.verify', [$batch, $batchEquipment]));

        $response = $this->actingAs($operator)->execute($batch, $step, ['equipment_id' => $eq->id]);
        $response->assertRedirect();
        $execution = $step->executions()->first();
        $this->assertSame($eq->id, $execution->equipment_id);
        $this->assertSame(WorkflowStep::STATUS_COMPLETED, $step->fresh()->status);
    }

    public function test_equipment_state_rechecked_server_side(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);
        $eq = Equipment::where('code', 'EQ-001')->firstOrFail();

        $this->actingAs($operator)->post(route('batches.equipment.store', $batch), ['equipment_id' => $eq->id]);
        $batchEquipment = $batch->equipment()->first();
        $this->actingAs($operator)->post(route('batches.equipment.verify', [$batch, $batchEquipment]));

        $eq->update(['is_active' => false]);

        $response = $this->actingAs($operator)->execute($batch, $step, ['equipment_id' => $eq->id]);
        $response->assertSessionHas('error');
        $this->assertSame(0, $step->executions()->count());
    }

    public function test_completed_step_cannot_be_executed_again(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        $this->actingAs($operator)->execute($batch, $step);
        $this->assertSame(1, $step->executions()->count());

        $response = $this->actingAs($operator)->execute($batch, $step);
        $response->assertSessionHas('error');
        $this->assertSame(1, $step->executions()->count());
    }

    public function test_user_without_permission_cannot_execute(): void
    {
        $operator = $this->user('operator@ebr.local');
        $nobody = User::create([
            'name' => 'بدون صلاحيات',
            'email' => 'nobody@ebr.local',
            'password' => 'password',
            'is_active' => true,
        ]);
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        $response = $this->actingAs($nobody)->execute($batch, $step);
        $response->assertForbidden();
    }

    public function test_guest_cannot_execute_step(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);
        $step = $this->step($batch, 1);

        auth()->logout();

        $response = $this->execute($batch, $step);
        $response->assertRedirect(route('login'));
    }

    public function test_full_flow_within_executions_allows_qc(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->startBatch($operator);
        $this->prepareFull($batch, $operator, $qa);

        foreach ($batch->workflowSteps as $step) {
            $response = $this->actingAs($operator)->execute($batch, $step);
            $response->assertRedirect();
        }

        $this->assertSame(5, $batch->stepExecutions()->count());
        $this->assertSame(
            5,
            $batch->stepExecutions()->where('validation_status', BatchStepExecution::VALIDATION_WITHIN)->count()
        );

        $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $this->assertSame(Batch::STATUS_QC, $batch->fresh()->status);
    }
}
