<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Models\BatchMaterial;
use App\Models\Equipment;
use App\Models\LineClearance;
use App\Models\Product;
use App\Models\QcResult;
use App\Models\RawMaterial;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * P8 — Final Electronic Batch Record: the unified, printable document that
 * represents the batch from creation to closure.
 */
class BatchRecordTest extends TestCase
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

    public function test_guest_cannot_access_final_record(): void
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

        $this->get(route('batches.record', $batch))->assertRedirect(route('login'));
    }

    public function test_operator_cannot_view_another_operators_batch_record(): void
    {
        $operator = $this->user('operator@ebr.local');
        $other = User::create([
            'name' => 'مشغل آخر',
            'email' => 'operator2@ebr.local',
            'password' => 'password',
            'role_id' => Role::where('name', 'operator')->first()->id,
            'is_active' => true,
        ]);
        $batch = $this->createBatch($operator);

        $this->actingAs($other)->get(route('batches.record', $batch))->assertForbidden();
    }

    public function test_operator_can_view_own_batch_record(): void
    {
        $operator = $this->user('operator@ebr.local');
        $batch = $this->createBatch($operator);

        $this->actingAs($operator)->get(route('batches.record', $batch))->assertOk();
    }

    public function test_record_shows_not_finalized_before_approval(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->toQaReview($operator, $qc, $qa);

        $response = $this->actingAs($qa)->get(route('batches.record', $batch));
        $response->assertOk();
        $response->assertSee('NOT FINALIZED');
    }

    public function test_final_record_available_after_approval(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->readyBatch($operator, $qc, $qa);

        $this->approve($qa, $batch);
        $this->assertSame(Batch::STATUS_APPROVED, $batch->fresh()->status);

        $response = $this->actingAs($qa)->get(route('batches.record', $batch));
        $response->assertOk();
        $response->assertSee('FINALIZED');
        $response->assertSee('READY FOR APPROVAL');
        $response->assertSee('اعتماد QA');
    }

    public function test_full_end_to_end_final_record_after_closure(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->readyBatch($operator, $qc, $qa);

        $this->approve($qa, $batch);
        $this->actingAs($qa)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_CLOSED, 'password' => 'password']);
        $this->assertSame(Batch::STATUS_CLOSED, $batch->fresh()->status);

        $response = $this->actingAs($qa)->get(route('batches.record', $batch));
        $response->assertOk();
        $response->assertSee('FINALIZED');
        $response->assertSee('READY FOR APPROVAL');

        // كل أقسام السجل النهائي
        foreach ([
            'بيانات التحضيرة',
            'منتج التحضيرة (Snapshot تاريخي)',
            'المواد الخام: التحقق والصرف',
            'المعدات المستخدمة',
            'جاهزية الخط (Line Clearance)',
            'خطوات التصنيع والتنفيذ',
            'الضوابط أثناء التشغيل (IPC)',
            'فحوصات الجودة (QC)',
            'الانحرافات',
            'الموازنة (Reconciliation)',
            'مراجعة Batch',
            'التوقيعات الإلكترونية',
            'ملخص سجل التدقيق (العمليات الحرجة)',
            'الحالة النهائية للسجل',
        ] as $heading) {
            $response->assertSee($heading);
        }

        // بيانات فعلية من قاعدة البيانات
        $response->assertSee(RawMaterial::first()->code);
        $response->assertSee(Equipment::first()->code);
        $response->assertSee('خلو منطقة العمل من بقايا التشغيلة السابقة');
        $response->assertSee('درجة حرارة الخلط');
        $response->assertSee('محتوى المادة الفعالة');
        $response->assertSee('ACCEPTABLE');
        $response->assertSee($batch->batch_number);
    }

    public function test_final_record_uses_product_snapshot_not_live_master_data(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->createBatch($operator);
        $snapshot = $batch->snapshot;

        Product::where('id', $batch->product_id)->update(['name' => 'اسم منتج معدل', 'code' => 'CHANGED-999']);

        $response = $this->actingAs($qa)->get(route('batches.record', $batch));
        $response->assertSee($snapshot['product_name']);
        $response->assertSee($snapshot['product_code']);
        $response->assertDontSee('اسم منتج معدل');
        $response->assertDontSee('CHANGED-999');
    }

    public function test_record_audit_summary_only_for_audit_permission(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->createBatch($operator);

        $this->actingAs($operator)->get(route('batches.record', $batch))
            ->assertOk()
            ->assertDontSee('ملخص سجل التدقيق (العمليات الحرجة)');

        $this->actingAs($qa)->get(route('batches.record', $batch))
            ->assertOk()
            ->assertSee('ملخص سجل التدقيق (العمليات الحرجة)');
    }

    public function test_print_route_returns_printable_document(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->toQaReview($operator, $qc, $qa);

        $response = $this->actingAs($qa)->get(route('batches.record.print', $batch));
        $response->assertOk();
        $response->assertSee('السجل الإلكتروني النهائي للتحضيرة');
        $response->assertSee($batch->batch_number);
        $response->assertDontSee('تسجيل الخروج');
    }

    public function test_closed_batch_cannot_be_modified(): void
    {
        $operator = $this->user('operator@ebr.local');
        $qc = $this->user('qc@ebr.local');
        $qa = $this->user('qa@ebr.local');
        $batch = $this->readyBatch($operator, $qc, $qa);

        $this->approve($qa, $batch);
        $this->actingAs($qa)->post(route('batches.transition', $batch), ['to' => Batch::STATUS_CLOSED, 'password' => 'password']);
        $this->assertSame(Batch::STATUS_CLOSED, $batch->fresh()->status);

        // لا يمكن تنفيذ خطوة
        $step = $batch->workflowSteps()->first();
        $this->actingAs($operator)->post(route('batches.steps.execute', [$batch, $step]), ['actual_value' => 1])
            ->assertSessionHas('error');

        // لا يمكن إضافة نتيجة QC
        $countBefore = $batch->qcResults()->count();
        $this->actingAs($qc)->post(route('batches.qc.store', $batch), [
            'test_name' => 'إضافي',
            'specification' => '—',
            'result_value' => '1',
            'status' => 'pass',
        ])->assertSessionHas('error');
        $this->assertSame($countBefore, $batch->qcResults()->count());

        // لا يمكن إضافة مادة للتحقق
        $materialsBefore = $batch->materials()->count();
        $this->actingAs($operator)->post(route('batches.materials.store', $batch), [
            'raw_material_id' => RawMaterial::first()->id,
            'theoretical_quantity' => 1,
            'tolerance' => 2,
        ])->assertSessionHas('error');
        $this->assertSame($materialsBefore, $batch->materials()->count());

        // لا يمكن اعتماد أو رفض
        $this->actingAs($qa)->post(route('batches.review.approve', $batch), ['purpose' => 'x', 'password' => 'password'])
            ->assertSessionHas('error');
    }

    // ------------------------------------------------------------------
    // Helpers (duplicate of the review-flow helpers)
    // ------------------------------------------------------------------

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

    private function approve(User $qa, Batch $batch): void
    {
        $this->actingAs($qa)->post(route('batches.review.approve', $batch), [
            'purpose' => 'مراجعة واعتماد السجل',
            'password' => 'password',
        ]);
    }
}
