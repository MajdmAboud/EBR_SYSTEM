<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\BatchMaterial;
use App\Models\BatchStepExecution;
use App\Models\Deviation;
use App\Models\ElectronicSignature;
use App\Models\IpcControl;
use App\Models\LineClearance;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\User;
use App\Models\WorkflowStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EbrEnhancementSchemaTest extends TestCase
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

    public function test_enhancement_tables_exist(): void
    {
        foreach (['batch_step_executions', 'line_clearances', 'ipc_controls', 'batch_reviews', 'batch_reconciliations'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "جدول {$table} غير موجود");
        }
    }

    public function test_enhancement_columns_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('equipment', ['qualification_status']));
        $this->assertTrue(Schema::hasColumns('workflow_steps', ['acceptance_min', 'acceptance_max', 'ipc_requirements']));
        $this->assertTrue(Schema::hasColumns('batch_materials', [
            'theoretical_quantity', 'tolerance', 'verification_status', 'verified_by', 'verified_at',
            'required_quantity', 'actual_quantity', 'difference', 'difference_pct', 'dispensed_by', 'dispensed_at',
        ]));
        $this->assertTrue(Schema::hasColumns('batch_equipment', ['verification_status', 'verified_by', 'verified_at']));
        $this->assertTrue(Schema::hasColumns('batches', ['snapshot']));
        $this->assertTrue(Schema::hasColumns('qc_results', ['reviewed_by', 'reviewed_at']));
        $this->assertTrue(Schema::hasColumns('deviations', [
            'relatable_type', 'relatable_id', 'investigation_notes', 'reviewed_by', 'reviewed_at', 'closed_by', 'closed_at',
        ]));
        $this->assertTrue(Schema::hasColumns('electronic_signatures', ['signable_type', 'signable_id']));
    }

    public function test_batch_snapshot_captured_on_creation(): void
    {
        $operator = $this->user('operator@ebr.local');
        $product = Product::first();
        $product->update(['qc_requirements' => [
            ['test_name' => 'محتوى المادة الفعالة', 'specification' => '95-105%'],
            ['test_name' => 'مظهر', 'specification' => 'مطابق'],
        ]]);

        $response = $this->actingAs($operator)->post(route('batches.store'), [
            'product_id' => $product->id,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
        ]);

        $response->assertRedirect();
        $batch = Batch::first();
        $this->assertNotNull($batch->snapshot);
        $this->assertSame($product->name, $batch->snapshot['product_name']);
        $this->assertSame($product->code, $batch->snapshot['product_code']);
        $this->assertCount(5, $batch->snapshot['steps']);
        $this->assertCount(2, $batch->snapshot['qc_requirements']);
        $this->assertSame('محتوى المادة الفعالة', $batch->snapshot['qc_requirements'][0]['test_name']);
    }

    public function test_batch_step_execution_relations(): void
    {
        $operator = $this->user('operator@ebr.local');
        $product = Product::first();
        $batch = Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-EXEC-'.uniqid(),
            'product_id' => $product->id,
            'status' => Batch::STATUS_IN_PROGRESS,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $operator->id,
        ]);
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
            'input_quantity' => 100,
            'output_quantity' => 95,
            'duration_minutes' => 30,
            'temperature' => 25.5,
            'actual_value' => 25.5,
            'validation_status' => 'within',
            'input_notes' => 'بداية',
            'output_notes' => 'نهاية',
            'remarks' => 'سليم',
        ]);

        $this->assertSame($batch->id, $execution->batch->id);
        $this->assertSame($step->id, $execution->workflowStep->id);
        $this->assertSame($operator->id, $execution->executor->id);
        $this->assertSame(95.0, (float) $batch->fresh()->stepExecutions()->first()->output_quantity);
    }

    public function test_line_clearance_relations_and_default_state(): void
    {
        $operator = $this->user('operator@ebr.local');
        $product = Product::first();
        $batch = Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-LC-'.uniqid(),
            'product_id' => $product->id,
            'status' => Batch::STATUS_IN_PROGRESS,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $operator->id,
        ]);

        $clearance = LineClearance::create([
            'batch_id' => $batch->id,
            'checklist' => ['نظافة الخط', 'خلو الخط من بقايا التشغيلة السابقة'],
            'confirmed_by' => $operator->id,
            'confirmed_at' => now(),
        ]);

        $this->assertSame(LineClearance::STATUS_PENDING, $clearance->fresh()->status);
        $this->assertSame($operator->id, $batch->fresh()->lineClearance->confirmed_by);
    }

    public function test_ipc_control_relations(): void
    {
        $qc = $this->user('qc@ebr.local');
        $product = Product::first();
        $batch = Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-IPC-'.uniqid(),
            'product_id' => $product->id,
            'status' => Batch::STATUS_IN_PROGRESS,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $qc->id,
        ]);
        $step = WorkflowStep::create([
            'batch_id' => $batch->id,
            'step_number' => 1,
            'name' => 'خطوة التحضير',
            'status' => WorkflowStep::STATUS_COMPLETED,
        ]);

        $ipc = IpcControl::create([
            'batch_id' => $batch->id,
            'workflow_step_id' => $step->id,
            'parameter' => 'درجة الحرارة',
            'target' => 25,
            'min_value' => 20,
            'max_value' => 30,
            'actual_value' => 26,
            'result' => IpcControl::RESULT_PASS,
            'performed_by' => $qc->id,
            'performed_at' => now(),
        ]);

        $this->assertSame($batch->id, $ipc->batch->id);
        $this->assertSame($step->id, $ipc->workflowStep->id);
        $this->assertSame($qc->id, $ipc->performer->id);
        $this->assertSame(26.0, (float) $batch->fresh()->ipcControls()->first()->actual_value);
    }

    public function test_deviation_can_relate_to_step_material_or_equipment(): void
    {
        $operator = $this->user('operator@ebr.local');
        $product = Product::first();
        $batch = Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-DEV-'.uniqid(),
            'product_id' => $product->id,
            'status' => Batch::STATUS_IN_PROGRESS,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $operator->id,
        ]);
        $step = WorkflowStep::create([
            'batch_id' => $batch->id,
            'step_number' => 1,
            'name' => 'خطوة التحضير',
            'status' => WorkflowStep::STATUS_COMPLETED,
        ]);

        $deviation = Deviation::create([
            'deviation_code' => 'DEV-TEST-REL-'.uniqid(),
            'batch_id' => $batch->id,
            'title' => 'انحراف',
            'description' => 'وصف',
            'severity' => 'major',
            'status' => Deviation::STATUS_OPEN,
            'reported_by' => $operator->id,
            'reported_at' => now(),
            'relatable_type' => WorkflowStep::class,
            'relatable_id' => $step->id,
        ]);

        $this->assertSame($step->id, $deviation->relatable->id);
        $this->assertTrue($batch->fresh()->deviations()->where('id', $deviation->id)->exists());
    }

    public function test_signature_can_bind_to_deviation_closure_context(): void
    {
        $qa = $this->user('qa@ebr.local');
        $product = Product::first();
        $batch = Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-SIG-'.uniqid(),
            'product_id' => $product->id,
            'status' => Batch::STATUS_QA_REVIEW,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $qa->id,
        ]);

        $signature = ElectronicSignature::create([
            'user_id' => $qa->id,
            'batch_id' => $batch->id,
            'signature_type' => ElectronicSignature::TYPE_DEVIATION_CLOSURE,
            'name' => $qa->name,
            'purpose' => 'إغلاق انحراف',
            'ip_address' => '127.0.0.1',
            'signed_at' => now(),
            'signable_type' => Deviation::class,
            'signable_id' => null,
        ]);

        $this->assertSame(Deviation::class, $signature->signable_type);
        $this->assertSame(ElectronicSignature::TYPE_DEVIATION_CLOSURE, $signature->signature_type);
    }

    public function test_material_verification_and_dispensing_fields(): void
    {
        $operator = $this->user('operator@ebr.local');
        $product = Product::first();
        $material = RawMaterial::first();
        $batch = Batch::create([
            'batch_number' => 'BATCH-'.now()->format('Y').'-MAT-'.uniqid(),
            'product_id' => $product->id,
            'status' => Batch::STATUS_IN_PROGRESS,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $operator->id,
        ]);

        $bm = BatchMaterial::create([
            'batch_id' => $batch->id,
            'raw_material_id' => $material->id,
            'theoretical_quantity' => 50,
            'tolerance' => 2,
            'quantity_used' => 49.8,
            'unit' => 'kg',
            'lot_number' => $material->lot_number,
            'verification_status' => 'verified',
            'verified_by' => $operator->id,
            'verified_at' => now(),
            'required_quantity' => 50,
            'actual_quantity' => 49.8,
            'difference' => -0.2,
            'difference_pct' => -0.4,
            'dispensed_by' => $operator->id,
            'dispensed_at' => now(),
        ]);

        $this->assertSame('verified', $bm->fresh()->verification_status);
        $this->assertSame(-0.4, (float) $bm->fresh()->difference_pct);
        $this->assertSame($operator->id, $bm->fresh()->dispensed_by);
    }
}
