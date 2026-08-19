<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Models\Equipment;
use App\Models\LineClearance;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkflowStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquipmentVerificationTest extends TestCase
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
            'batch_number' => 'BATCH-'.now()->format('Y').'-EQ-'.uniqid(),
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

    private function attachEquipment(Batch $batch, ?Equipment $equipment = null): BatchEquipment
    {
        $equipment ??= Equipment::where('code', 'EQ-001')->firstOrFail();

        return BatchEquipment::create([
            'batch_id' => $batch->id,
            'equipment_id' => $equipment->id,
            'usage_date' => now()->toDateString(),
            'verification_status' => BatchEquipment::VERIFICATION_PENDING,
        ]);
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

    public function test_operator_can_add_required_equipment_to_batch(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $eq = Equipment::where('code', 'EQ-001')->firstOrFail();

        $response = $this->actingAs($operator)->post(route('batches.equipment.store', $batch), ['equipment_id' => $eq->id]);

        $response->assertRedirect();
        $be = $batch->equipment()->first();
        $this->assertNotNull($be);
        $this->assertSame(BatchEquipment::VERIFICATION_PENDING, $be->verification_status);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => BatchEquipment::class, 'entity_id' => $be->id, 'action' => 'equipment_add']);
    }

    public function test_operator_can_verify_equipment_happy_path(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $be = $this->attachEquipment($batch);

        $response = $this->actingAs($operator)->post(route('batches.equipment.verify', [$batch, $be]));

        $response->assertRedirect();
        $fresh = $be->fresh();
        $this->assertSame(BatchEquipment::VERIFICATION_VERIFIED, $fresh->verification_status);
        $this->assertSame($operator->id, $fresh->verified_by);
        $this->assertNotNull($fresh->verified_at);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => BatchEquipment::class, 'entity_id' => $be->id, 'action' => 'equipment_verify']);
    }

    public function test_equipment_that_does_not_exist_cannot_be_added(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);

        $response = $this->actingAs($operator)->post(route('batches.equipment.store', $batch), ['equipment_id' => 999999]);
        $response->assertSessionHasErrors('equipment_id');
        $this->assertSame(0, $batch->equipment()->count());
    }

    public function test_verify_rejects_inactive_equipment(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $eq = Equipment::create([
            'code' => 'EQ-INACTIVE', 'name' => 'معدة معطلة', 'is_active' => false,
        ]);
        $be = $this->attachEquipment($batch, $eq);

        $response = $this->actingAs($operator)->post(route('batches.equipment.verify', [$batch, $be]));
        $response->assertSessionHas('error');
        $fresh = $be->fresh();
        $this->assertSame(BatchEquipment::VERIFICATION_REJECTED, $fresh->verification_status);
        $this->assertNotNull($fresh->verification_notes);
    }

    public function test_verify_rejects_not_qualified_equipment(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $eq = Equipment::create([
            'code' => 'EQ-NOT-QUAL', 'name' => 'معدة غير مؤهلة', 'is_active' => true,
            'qualification_status' => Equipment::NOT_QUALIFIED,
        ]);
        $be = $this->attachEquipment($batch, $eq);

        $response = $this->actingAs($operator)->post(route('batches.equipment.verify', [$batch, $be]));
        $response->assertSessionHas('error');
        $this->assertSame(BatchEquipment::VERIFICATION_REJECTED, $be->fresh()->verification_status);
        $this->assertStringContainsString('مؤهلة', $be->fresh()->verification_notes);
    }

    public function test_verify_rejects_expired_calibration(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $eq = Equipment::create([
            'code' => 'EQ-EXP-CAL', 'name' => 'معايرة منتهية', 'is_active' => true,
            'qualification_status' => Equipment::QUALIFIED,
            'calibration_date' => now()->subYear()->toDateString(),
            'calibration_due_date' => now()->subDay()->toDateString(),
        ]);
        $be = $this->attachEquipment($batch, $eq);

        $response = $this->actingAs($operator)->post(route('batches.equipment.verify', [$batch, $be]));
        $response->assertSessionHas('error');
        $this->assertSame(BatchEquipment::VERIFICATION_REJECTED, $be->fresh()->verification_status);
        $this->assertStringContainsString('معايرة', $be->fresh()->verification_notes);
    }

    public function test_transition_to_qc_blocked_with_unverified_equipment(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->batchFor($operator);
        $this->attachEquipment($batch);
        $this->completeSteps($batch, $operator);
        $this->approveLineClearance($batch, $operator, $qa);

        $response = $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_IN_PROGRESS, $batch->fresh()->status);
    }

    public function test_transition_blocked_when_forged_verified_flag_but_equipment_invalid(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->batchFor($operator);
        $eq = Equipment::create([
            'code' => 'EQ-BYPASS', 'name' => 'معدة غير مؤهلة', 'is_active' => true,
            'qualification_status' => Equipment::NOT_QUALIFIED,
        ]);
        $be = $this->attachEquipment($batch, $eq);
        $be->update(['verification_status' => BatchEquipment::VERIFICATION_VERIFIED]);
        $this->completeSteps($batch, $operator);
        $this->approveLineClearance($batch, $operator, $qa);

        $response = $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_IN_PROGRESS, $batch->fresh()->status);
    }

    public function test_transition_allowed_after_all_conditions_met(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->batchFor($operator);
        $be = $this->attachEquipment($batch);
        $this->completeSteps($batch, $operator);
        $this->approveLineClearance($batch, $operator, $qa);

        $this->actingAs($operator)->post(route('batches.equipment.verify', [$batch, $be]));
        $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $this->assertSame(Batch::STATUS_QC, $batch->fresh()->status);
    }

    public function test_operator_without_equipment_verify_permission_cannot_verify(): void
    {
        $qc = $this->user('qc@ebr.local');
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $be = $this->attachEquipment($batch);

        $response = $this->actingAs($qc)->post(route('batches.equipment.verify', [$batch, $be]));
        $response->assertForbidden();
        $this->assertSame(BatchEquipment::VERIFICATION_PENDING, $be->fresh()->verification_status);
    }

    public function test_guest_cannot_verify_equipment(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $be = $this->attachEquipment($batch);

        $response = $this->post(route('batches.equipment.verify', [$batch, $be]));
        $response->assertRedirect(route('login'));
    }

    public function test_verify_not_allowed_when_batch_not_in_progress(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->batchFor($operator);
        $be = $this->attachEquipment($batch);
        $batch->update(['status' => Batch::STATUS_CLOSED]);

        $response = $this->actingAs($operator)->post(route('batches.equipment.verify', [$batch, $be]));
        $response->assertSessionHas('error');
        $this->assertSame(BatchEquipment::VERIFICATION_PENDING, $be->fresh()->verification_status);
    }
}
