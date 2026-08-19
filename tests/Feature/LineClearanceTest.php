<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Equipment;
use App\Models\LineClearance;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LineClearanceTest extends TestCase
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
        $product = Product::first();

        $this->actingAs($user)->post(route('batches.store'), [
            'product_id' => $product->id,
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

    public function test_line_clearance_auto_created_with_batch_template(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->createBatch($operator);

        $clearance = $batch->fresh()->lineClearance;
        $this->assertNotNull($clearance);
        $this->assertSame(LineClearance::STATUS_PENDING, $clearance->status);
        $this->assertTrue(count($clearance->checklist) === 5);
        $this->assertTrue($clearance->batch_id === $batch->id);
    }

    public function test_line_clearance_bound_to_correct_batch(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch1 = $this->startBatch($operator);
        $batch2 = $this->startBatch($operator);

        $this->actingAs($operator)->post(route('batches.line-clearance.confirm', $batch1), ['items' => $this->allKeys()]);

        $this->assertSame($batch1->id, $batch1->fresh()->lineClearance->batch_id);
        $this->assertTrue($batch2->fresh()->lineClearance->status === LineClearance::STATUS_PENDING);
    }

    public function test_operator_can_confirm_line_clearance_with_complete_checklist(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);

        $response = $this->actingAs($operator)->post(route('batches.line-clearance.confirm', $batch), ['items' => $this->allKeys()]);

        $response->assertRedirect();
        $fresh = $batch->fresh()->lineClearance;
        $this->assertSame(LineClearance::STATUS_CONFIRMED, $fresh->status);
        $this->assertSame($operator->id, $fresh->confirmed_by);
        $this->assertNotNull($fresh->confirmed_at);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => LineClearance::class, 'entity_id' => $fresh->id, 'action' => 'line_clearance_confirm']);
    }

    public function test_confirm_rejects_incomplete_checklist(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);

        $response = $this->actingAs($operator)->post(route('batches.line-clearance.confirm', $batch), ['items' => ['no_residue']]);
        $response->assertSessionHas('error');
        $this->assertSame(LineClearance::STATUS_PENDING, $batch->fresh()->lineClearance->status);
    }

    public function test_confirm_rejects_invalid_checklist_keys(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);

        $response = $this->actingAs($operator)->post(route('batches.line-clearance.confirm', $batch), ['items' => ['no_residue', 'bogus_key']]);
        $response->assertSessionHas('error');
        $this->assertSame(LineClearance::STATUS_PENDING, $batch->fresh()->lineClearance->status);
    }

    public function test_qa_can_verify_and_approve_confirmed_line_clearance(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->startBatch($operator);

        $this->actingAs($operator)->post(route('batches.line-clearance.confirm', $batch), ['items' => $this->allKeys()]);
        $response = $this->actingAs($qa)->post(route('batches.line-clearance.verify', $batch), ['remarks' => 'الخط جاهز للتصنيع']);

        $response->assertRedirect();
        $fresh = $batch->fresh()->lineClearance;
        $this->assertSame(LineClearance::STATUS_APPROVED, $fresh->status);
        $this->assertSame($qa->id, $fresh->verified_by);
        $this->assertNotNull($fresh->verified_at);
        $this->assertSame('الخط جاهز للتصنيع', $fresh->remarks);
        $this->assertDatabaseHas('audit_trails', ['entity_type' => LineClearance::class, 'entity_id' => $fresh->id, 'action' => 'line_clearance_verify']);
    }

    public function test_verify_requires_confirmation_first(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->startBatch($operator);

        $response = $this->actingAs($qa)->post(route('batches.line-clearance.verify', $batch), ['remarks' => 'بدون تأكيد']);
        $response->assertSessionHas('error');
        $this->assertSame(LineClearance::STATUS_PENDING, $batch->fresh()->lineClearance->status);
    }

    public function test_transition_to_qc_blocked_without_line_clearance_approval(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);

        $response = $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_IN_PROGRESS, $batch->fresh()->status);
    }

    public function test_transition_blocked_when_line_clearance_status_forged(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);

        $batch->fresh()->lineClearance->update([
            'status' => LineClearance::STATUS_APPROVED,
            'checklist' => [['key' => 'no_residue', 'label' => 'خلو منطقة العمل', 'checked' => true]],
        ]);

        $response = $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $response->assertSessionHas('error');
        $this->assertSame(Batch::STATUS_IN_PROGRESS, $batch->fresh()->status);
    }

    public function test_operator_cannot_verify_line_clearance(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);

        $response = $this->actingAs($operator)->post(route('batches.line-clearance.verify', $batch), ['remarks' => 'محاولة']);
        $response->assertForbidden();
    }

    public function test_qa_cannot_confirm_line_clearance(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->startBatch($operator);

        $response = $this->actingAs($qa)->post(route('batches.line-clearance.confirm', $batch), ['items' => $this->allKeys()]);
        $response->assertForbidden();
        $this->assertSame(LineClearance::STATUS_PENDING, $batch->fresh()->lineClearance->status);
    }

    public function test_guest_cannot_confirm_line_clearance(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->startBatch($operator);

        auth()->logout();

        $response = $this->post(route('batches.line-clearance.confirm', $batch), ['items' => $this->allKeys()]);
        $response->assertRedirect(route('login'));
    }

    public function test_full_flow_allows_transition_after_materials_equipment_and_line_clearance(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $rm = RawMaterial::where('code', 'RM-001')->firstOrFail();
        $eq = Equipment::where('code', 'EQ-001')->firstOrFail();

        $batch = $this->startBatch($operator);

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

        foreach ($batch->workflowSteps as $step) {
            $this->actingAs($operator)->post(route('batches.steps.execute', [$batch, $step]), [
                'input_quantity' => 100,
                'output_quantity' => 100,
                'duration_minutes' => 30,
            ]);
        }

        $this->actingAs($operator)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_QC]);
        $this->assertSame(Batch::STATUS_QC, $batch->fresh()->status);
    }
}
