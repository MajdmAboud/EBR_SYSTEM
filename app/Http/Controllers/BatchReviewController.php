<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\BatchReview;
use App\Models\ElectronicSignature;
use App\Services\AuditTrailService;
use App\Services\BatchReviewService;
use App\Services\ElectronicSignatureService;
use App\Services\ReconciliationService;
use App\Services\WorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Batch Review dashboard (QA-only). Every readiness flag is computed
 * server-side by BatchReviewService — QA can approve or reject but can never
 * change a computed result.
 */
class BatchReviewController extends Controller
{
    public function __construct(
        private readonly BatchReviewService $review,
        private readonly ReconciliationService $reconciliation,
        private readonly WorkflowService $workflow,
        private readonly AuditTrailService $audit,
        private readonly ElectronicSignatureService $signatures,
    ) {}

    public function show(Batch $batch): View
    {
        $this->authorize('review', $batch);

        $batch->load([
            'product', 'creator', 'materials.rawMaterial', 'equipment.equipment',
            'workflowSteps.executions', 'ipcControls', 'qcResults.tester', 'deviations',
            'review', 'reconciliation', 'signatures.user', 'stepExecutions', 'lineClearance',
        ]);

        return view('batches.review', [
            'batch' => $batch,
            'summary' => $this->review->compute($batch),
        ]);
    }

    public function storeReconciliation(Request $request, Batch $batch): RedirectResponse
    {
        $this->authorize('review', $batch);

        $data = $request->validate([
            'input_quantity' => ['required', 'numeric', 'min:0'],
            'output_quantity' => ['required', 'numeric', 'min:0'],
            'waste_quantity' => ['nullable', 'numeric', 'min:0'],
            'expected_output' => ['required', 'numeric', 'gt:0'],
            'allowed_tolerance' => ['required', 'numeric', 'min:0'],
            'actual_output' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $this->reconciliation->store($batch, $data, $request->user());

            return back()->with('success', 'تم تسجيل الموازنة');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function approve(Request $request, Batch $batch): RedirectResponse
    {
        $this->authorize('approve', $batch);

        if ($batch->status !== Batch::STATUS_QA_REVIEW) {
            return back()->with('error', 'لا يمكن الاعتماد إلا أثناء مراجعة QA');
        }

        $data = $request->validate([
            'purpose' => ['required', 'string', 'max:500'],
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check($data['password'], $request->user()->getAuthPassword())) {
            return back()->with('error', 'كلمة المرور غير صحيحة');
        }

        $batch->load([
            'materials.rawMaterial', 'equipment.equipment',
            'workflowSteps.executions', 'ipcControls', 'qcResults', 'deviations',
            'reconciliation', 'stepExecutions', 'lineClearance',
        ]);
        $summary = $this->review->compute($batch);

        if (! ($summary['all_ok'] ?? false)) {
            return back()->with('error', 'لا يمكن الاعتماد — يوجد فحص واحد أو أكثر غير مكتمل');
        }

        try {
            DB::transaction(function () use ($batch, $summary, $data, $request) {
                $review = BatchReview::create([
                    'batch_id' => $batch->id,
                    'status' => BatchReview::STATUS_APPROVED,
                    'decision' => BatchReview::STATUS_APPROVED,
                    'notes' => $data['purpose'],
                    'review_summary' => $summary,
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                ]);

                $this->signatures->create(
                    ElectronicSignature::TYPE_APPROVAL,
                    $review,
                    $batch,
                    $request->user(),
                    $data['password'],
                    'اعتماد السجل بعد اكتمال مراجعة Batch ('.($request->user()->role?->name ?? '').' — الحالة: '.$batch->status.') — '.$data['purpose'],
                    $request->ip(),
                );

                $this->audit->record($review, 'batch_review_approved', 'اعتماد السجل بعد اكتمال مراجعة Batch', [], $summary['flags']);
            });

            $this->workflow->transition($batch, Batch::STATUS_APPROVED, $data['purpose']);

            return redirect()->route('batches.show', $batch)->with('success', 'تم اعتماد السجل');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('batch.approve_failed', ['batch_id' => $batch->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر اعتماد السجل');
        }
    }

    public function reject(Request $request, Batch $batch): RedirectResponse
    {
        $this->authorize('reject', $batch);

        if ($batch->status !== Batch::STATUS_QA_REVIEW) {
            return back()->with('error', 'لا يمكن الرفض إلا أثناء مراجعة QA');
        }

        $data = $request->validate([
            'notes' => ['required', 'string', 'max:2000'],
            'password' => ['required', 'string'],
        ]);

        try {
            $batch->load([
                'materials.rawMaterial', 'equipment.equipment',
                'workflowSteps.executions', 'ipcControls', 'qcResults', 'deviations',
                'reconciliation', 'stepExecutions', 'lineClearance',
            ]);
            $summary = $this->review->compute($batch);

            DB::transaction(function () use ($batch, $summary, $data, $request) {
                $review = BatchReview::create([
                    'batch_id' => $batch->id,
                    'status' => BatchReview::STATUS_REJECTED,
                    'decision' => BatchReview::STATUS_REJECTED,
                    'notes' => $data['notes'],
                    'review_summary' => $summary,
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                ]);

                $this->signatures->create(
                    ElectronicSignature::TYPE_REJECTION,
                    $review,
                    $batch,
                    $request->user(),
                    $data['password'],
                    'رفض السجل: '.$data['notes'],
                    $request->ip(),
                );

                $this->audit->record($review, 'batch_review_rejected', 'رفض السجل: '.$data['notes'], [], $summary['flags']);
            });

            $this->workflow->transition($batch, Batch::STATUS_REJECTED, $data['notes']);

            return redirect()->route('batches.show', $batch)->with('success', 'تم رفض السجل');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('batch.reject_failed', ['batch_id' => $batch->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر رفض السجل');
        }
    }
}
