<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Product;
use App\Models\QcResult;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * P9 — Reports: aggregate views of batches, QC results and deviations.
 */
class ReportTest extends TestCase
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

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('reports.batches'))->assertRedirect(route('login'));
        $this->get(route('reports.qc'))->assertRedirect(route('login'));
        $this->get(route('reports.deviations'))->assertRedirect(route('login'));
    }

    public function test_operator_without_reports_permission_is_denied(): void
    {
        $operator = $this->user('operator@ebr.local');

        $this->actingAs($operator)->get(route('reports.batches'))->assertForbidden();
        $this->actingAs($operator)->get(route('reports.qc'))->assertForbidden();
        $this->actingAs($operator)->get(route('reports.deviations'))->assertForbidden();
    }

    public function test_admin_can_view_batch_summary_report(): void
    {
        $admin = $this->user('admin@ebr.local');
        $product = Product::first();
        $batch = Batch::create([
            'batch_number' => 'RPT-BATCH-001',
            'product_id' => $product->id,
            'status' => Batch::STATUS_DRAFT,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->get(route('reports.batches'))
            ->assertOk()
            ->assertSee('RPT-BATCH-001')
            ->assertSee($product->name);
    }

    public function test_batch_summary_report_filters(): void
    {
        $admin = $this->user('admin@ebr.local');
        $product = Product::first();
        $batch = Batch::create([
            'batch_number' => 'RPT-FILTER-001',
            'product_id' => $product->id,
            'status' => Batch::STATUS_QA_REVIEW,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $admin->id,
        ]);

        // by batch number
        $this->actingAs($admin)->get(route('reports.batches', ['batch_number' => 'RPT-FILTER-001']))
            ->assertOk()
            ->assertSee('RPT-FILTER-001');

        // by status — must not include the draft batch from another test
        $this->actingAs($admin)->get(route('reports.batches', ['status' => Batch::STATUS_QA_REVIEW]))
            ->assertOk()
            ->assertSee('RPT-FILTER-001');

        // by product
        $this->actingAs($admin)->get(route('reports.batches', ['product_id' => $product->id]))
            ->assertOk()
            ->assertSee('RPT-FILTER-001');

        // by date range
        $this->actingAs($admin)->get(route('reports.batches', [
            'date_from' => now()->subDay()->toDateString(),
            'date_to' => now()->addDay()->toDateString(),
        ]))->assertOk()->assertSee('RPT-FILTER-001');

        // no match
        $this->actingAs($admin)->get(route('reports.batches', ['batch_number' => 'NOPE-123']))
            ->assertOk()
            ->assertDontSee('RPT-FILTER-001');
    }

    public function test_qc_summary_report(): void
    {
        $admin = $this->user('admin@ebr.local');
        $product = Product::first();
        $batch = Batch::create([
            'batch_number' => 'RPT-QC-001',
            'product_id' => $product->id,
            'status' => Batch::STATUS_QC,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $admin->id,
        ]);
        $batch->qcResults()->create([
            'test_name' => 'محتوى المادة الفعالة',
            'specification' => '95-105%',
            'method' => 'HPLC',
            'result_value' => '102',
            'unit' => '%',
            'status' => QcResult::STATUS_PASS,
        ]);

        $this->actingAs($admin)->get(route('reports.qc'))
            ->assertOk()
            ->assertSee('RPT-QC-001')
            ->assertSee('102');

        $this->actingAs($admin)->get(route('reports.qc', ['status' => QcResult::STATUS_PASS]))
            ->assertOk()
            ->assertSee('102');

        $this->actingAs($admin)->get(route('reports.qc', ['status' => QcResult::STATUS_FAIL]))
            ->assertOk()
            ->assertSee('لا توجد نتائج مطابقة');
    }

    public function test_deviation_summary_report(): void
    {
        $admin = $this->user('admin@ebr.local');
        $product = Product::first();
        $batch = Batch::create([
            'batch_number' => 'RPT-DEV-001',
            'product_id' => $product->id,
            'status' => Batch::STATUS_IN_PROGRESS,
            'planned_quantity' => 100,
            'unit' => 'علبة',
            'manufacture_date' => now()->toDateString(),
            'expiry_date' => now()->addYears(2)->toDateString(),
            'created_by' => $admin->id,
        ]);
        $batch->deviations()->create([
            'deviation_code' => 'DEV-TEST-0001',
            'title' => 'عنوان الانحراف الاختباري',
            'workflow_step_id' => null,
            'description' => 'انحراف اختباري',
            'action' => 'إيقاف',
            'reported_by' => $admin->id,
            'status' => 'open',
            'reported_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('reports.deviations'))
            ->assertOk()
            ->assertSee('DEV-TEST-0001')
            ->assertSee('RPT-DEV-001');

        $this->actingAs($admin)->get(route('reports.deviations', ['status' => 'open']))
            ->assertOk()
            ->assertSee('DEV-TEST-0001');

        $this->actingAs($admin)->get(route('reports.deviations', ['status' => 'closed']))
            ->assertOk()
            ->assertDontSee('DEV-TEST-0001');
    }
}
