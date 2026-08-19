<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\ElectronicSignature;
use App\Models\Equipment;
use App\Models\LineClearance;
use App\Models\Product;
use App\Models\QcResult;
use App\Models\RawMaterial;
use App\Models\WorkflowStep;
use App\Services\AuditTrailService;
use App\Services\BatchSnapshotService;
use App\Services\ElectronicSignatureService;
use App\Services\StepExecutionService;
use App\Services\WorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class BatchController extends Controller
{
    private const STEP_TEMPLATE = [
        'خلط المواد الخام',
        'تشكيل/تلبيس',
        'التغليف الأولي',
        'التغليف النهائي',
        'الفحص البصري',
    ];

    public function __construct(
        private readonly WorkflowService $workflow,
        private readonly AuditTrailService $audit,
        private readonly BatchSnapshotService $snapshot,
        private readonly StepExecutionService $stepExecution,
        private readonly ElectronicSignatureService $signatures,
    ) {}

    public function index(): View
    {
        $batches = Batch::with('product', 'creator')
            ->when(! auth()->user()->hasRole(['admin', 'qa', 'qc']), fn ($q) => $q->where('created_by', auth()->id()))
            ->latest()
            ->paginate(20);

        return view('batches.index', ['batches' => $batches]);
    }

    public function create(): View
    {
        return view('batches.form', [
            'batch' => null,
            'products' => Product::where('is_active', true)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'planned_quantity' => ['required', 'numeric', 'min:0.001'],
            'unit' => ['required', 'string', 'max:20'],
            'manufacture_date' => ['required', 'date'],
            'expiry_date' => ['required', 'date', 'after:manufacture_date'],
            'notes' => ['nullable', 'string'],
        ]);

        try {
            $batch = DB::transaction(function () use ($data) {
                $product = Product::findOrFail($data['product_id']);
                $batch = Batch::create(array_merge($data, [
                    'batch_number' => $this->nextBatchNumber(),
                    'status' => Batch::STATUS_DRAFT,
                    'created_by' => Auth::id(),
                    'snapshot' => $this->snapshot->for($product, self::STEP_TEMPLATE),
                ]));

                foreach (self::STEP_TEMPLATE as $i => $name) {
                    WorkflowStep::create([
                        'batch_id' => $batch->id,
                        'step_number' => $i + 1,
                        'name' => $name,
                        'status' => WorkflowStep::STATUS_PENDING,
                        'ipc_requirements' => WorkflowStep::defaultIpcRequirements($i + 1),
                    ]);
                }

                LineClearance::create([
                    'batch_id' => $batch->id,
                    'status' => LineClearance::STATUS_PENDING,
                    'checklist' => LineClearance::defaultChecklist(),
                ]);

                $this->audit->record($batch, 'create', 'تم إنشاء سجل التحضيرة');

                return $batch;
            });

            Log::info('batch.created', ['id' => $batch->id, 'number' => $batch->batch_number]);

            return redirect()->route('batches.show', $batch)->with('success', 'تم إنشاء السجل مع قالب الخطوات');
        } catch (\Throwable $e) {
            Log::error('batch.create_failed', ['error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'تعذر إنشاء السجل');
        }
    }

    public function show(Batch $batch): View
    {
        $batch->load([
            'product', 'creator', 'materials.rawMaterial', 'equipment.equipment',
            'workflowSteps.performer', 'workflowSteps.executions.executor', 'qcResults.tester', 'deviations', 'signatures.user',
            'ipcControls.performer',
        ]);

        return view('batches.show', [
            'batch' => $batch,
            'materials' => RawMaterial::where('is_active', true)->get(),
            'equipment' => Equipment::where('is_active', true)->get(),
        ]);
    }

    public function transition(Request $request, Batch $batch): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', 'string'],
            'reason' => ['nullable', 'string'],
            'password' => ['required_if:to,closed', 'nullable', 'string'],
        ]);

        try {
            DB::transaction(function () use ($request, $batch, $data) {
                if ($data['to'] === Batch::STATUS_CLOSED) {
                    $this->signatures->create(
                        ElectronicSignature::TYPE_BATCH_CLOSURE,
                        $batch,
                        $batch,
                        $request->user(),
                        (string) ($data['password'] ?? ''),
                        $data['reason'] ?? null,
                        $request->ip(),
                    );
                }

                $this->workflow->transition($batch, $data['to'], $data['reason'] ?? null);
            });

            return back()->with('success', "تم تغيير حالة السجل إلى: {$batch->fresh()->status}");
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function executeStep(Request $request, Batch $batch, WorkflowStep $step): RedirectResponse
    {
        if ($step->batch_id !== $batch->id) {
            abort(404);
        }

        $data = $request->validate([
            'input_quantity' => ['nullable', 'numeric', 'min:0'],
            'output_quantity' => ['nullable', 'numeric', 'min:0'],
            'duration_minutes' => ['nullable', 'integer', 'min:0'],
            'temperature' => ['nullable', 'numeric'],
            'equipment_id' => ['nullable', 'exists:equipment,id'],
            'actual_value' => ['nullable', 'numeric'],
            'input_notes' => ['nullable', 'string'],
            'output_notes' => ['nullable', 'string'],
            'remarks' => ['nullable', 'string'],
        ]);

        try {
            $this->stepExecution->execute($batch, $step, $data, Auth::user());

            return back()->with('success', 'تم تنفيذ الخطوة');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('workflow.step_failed', ['step_id' => $step->id, 'batch_id' => $batch->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر تنفيذ الخطوة');
        }
    }

    public function storeQc(Request $request, Batch $batch): RedirectResponse
    {
        if (! Auth::user()->hasRole('qc')) {
            return back()->with('error', 'إدخال نتائج QC متاح لدور مراقب الجودة فقط — مدير النظام لا يدخل نتائج الفحوصات');
        }

        $data = $request->validate([
            'test_name' => ['required', 'string', 'max:191'],
            'specification' => ['required', 'string', 'max:191'],
            'method' => ['nullable', 'string', 'max:191'],
            'result_value' => ['required', 'string', 'max:191'],
            'unit' => ['nullable', 'string', 'max:20'],
            'status' => ['required', 'in:pass,fail'],
            'remarks' => ['nullable', 'string'],
        ]);

        if ($batch->status !== Batch::STATUS_QC) {
            return back()->with('error', 'لا يمكن إدخال نتيجة فحص إلا أثناء مرحلة مراقبة الجودة');
        }

        try {
            $result = QcResult::create(array_merge($data, [
                'batch_id' => $batch->id,
                'tested_by' => Auth::id(),
                'tested_at' => now(),
            ]));
            $this->audit->record($result, 'create', 'إدخال نتيجة فحص جودة');
            Log::info('qc.result_added', ['id' => $result->id, 'batch_id' => $batch->id]);

            return back()->with('success', 'تم حفظ نتيجة الفحص');
        } catch (\Throwable $e) {
            Log::error('qc.result_failed', ['batch_id' => $batch->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر حفظ النتيجة');
        }
    }

    /**
     * Legacy standalone signature endpoint. The signature type is never taken
     * from the request — it is resolved server-side: QA approval signatures are
     * bound to the batch's latest BatchReview so they can never be forged for
     * execution/QC/rejection contexts through this route.
     */
    public function sign(Request $request, Batch $batch): RedirectResponse
    {
        if (! Auth::user()->hasRole('qa')) {
            return back()->with('error', 'التوقيع الإلكتروني متاح لدور ضمان الجودة فقط — مدير النظام لا يوقّع العمليات التشغيلية');
        }

        $data = $request->validate([
            'purpose' => ['required', 'string', 'max:500'],
            'password' => ['required', 'string'],
        ]);

        if ($batch->status !== Batch::STATUS_QA_REVIEW) {
            return back()->with('error', 'لا يمكن التوقيع إلا أثناء مراجعة QA');
        }

        try {
            $review = $batch->review()->latest('id')->first();
            if (! $review) {
                return back()->with('error', 'لا يوجد سجل مراجعة لهذه التشغيلة — استخدم مراجعة Batch للاعتماد');
            }

            $this->signatures->create(
                ElectronicSignature::TYPE_APPROVAL,
                $review,
                $batch,
                $request->user(),
                $data['password'],
                $data['purpose'],
                $request->ip(),
            );

            return back()->with('success', 'تم التوقيع بنجاح');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function nextBatchNumber(): string
    {
        $year = now()->format('Y');
        $last = Batch::whereYear('created_at', $year)->max('id') ?? 0;

        return 'BATCH-'.$year.'-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
