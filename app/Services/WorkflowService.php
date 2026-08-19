<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Models\BatchMaterial;
use App\Models\BatchReview;
use App\Models\BatchStepExecution;
use App\Models\Deviation;
use App\Models\ElectronicSignature;
use App\Models\Equipment;
use App\Models\IpcControl;
use App\Models\LineClearance;
use App\Models\QcResult;
use App\Models\WorkflowStep;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WorkflowService
{
    public function __construct(
        private readonly AuditTrailService $audit,
    ) {}

    /**
     * Allowed transitions per system flow.
     */
    public const TRANSITIONS = [
        Batch::STATUS_DRAFT => [Batch::STATUS_IN_PROGRESS, Batch::STATUS_ON_HOLD],
        Batch::STATUS_IN_PROGRESS => [Batch::STATUS_QC, Batch::STATUS_ON_HOLD],
        Batch::STATUS_QC => [Batch::STATUS_QA_REVIEW, Batch::STATUS_REJECTED, Batch::STATUS_ON_HOLD],
        Batch::STATUS_QA_REVIEW => [Batch::STATUS_APPROVED, Batch::STATUS_REJECTED, Batch::STATUS_ON_HOLD],
        Batch::STATUS_APPROVED => [Batch::STATUS_CLOSED, Batch::STATUS_ON_HOLD],
        Batch::STATUS_ON_HOLD => [Batch::STATUS_DRAFT, Batch::STATUS_IN_PROGRESS, Batch::STATUS_QC, Batch::STATUS_QA_REVIEW, Batch::STATUS_APPROVED],
    ];

    /**
     * Business guards per transition. Each returns an error string or null.
     */
    public const GUARDS = [
        'draft.in_progress' => 'batch_ready',
        'in_progress.qc' => 'manufacturing_completed',
        'qc.qa_review' => 'qc_passed',
        'qa_review.approved' => 'batch_review_completed',
        'approved.closed' => 'qa_signature',
    ];

    /**
     * Move a batch to the given status. Throws \RuntimeException on guard failure.
     */
    public function transition(Batch $batch, string $to, ?string $reason = null): Batch
    {
        $user = auth()->user();
        if ($user && $user->hasRole('admin')) {
            throw new \RuntimeException('دور مدير النظام لا يدير حالات سير العمل التشغيلية — إدارة النظام لا تُعدّ تشغيلاً');
        }

        $from = $batch->status;
        if ($from === $to) {
            return $batch;
        }

        if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            throw new \RuntimeException("انتقال غير مسموح من {$from} إلى {$to}");
        }

        $guard = self::GUARDS["{$from}.{$to}"] ?? null;
        if ($guard !== null && ! $this->guardMethod($guard)($batch)) {
            throw new \RuntimeException($this->guardMessage($guard));
        }

        DB::transaction(function () use ($batch, $to, $reason) {
            $old = $batch->status;
            $batch->status = $to;
            $batch->save();
            $this->audit->record($batch, 'status_change', "تغيير الحالة من {$old} إلى {$to}", ['status' => $old], ['status' => $to]);
            Log::info('batch.status_changed', ['batch_id' => $batch->id, 'from' => $old, 'to' => $to, 'reason' => $reason]);
        });

        return $batch->fresh();
    }

    public function batchReady(Batch $batch): bool
    {
        return $batch->product_id !== null
            && $batch->planned_quantity !== null
            && $batch->manufacture_date !== null;
    }

    /**
     * Every workflow step must be completed AND backed by a real execution that
     * fell within the acceptance range. A forged status flag or an OOS result
     * can never satisfy the guard.
     */
    public function stepsCompleted(Batch $batch): bool
    {
        $steps = $batch->workflowSteps()->get();

        if ($steps->isEmpty()) {
            return false;
        }

        foreach ($steps as $step) {
            if ($step->status !== WorkflowStep::STATUS_COMPLETED) {
                return false;
            }

            $within = $step->executions()
                ->where('validation_status', BatchStepExecution::VALIDATION_WITHIN)
                ->exists();

            if (! $within) {
                return false;
            }
        }

        return true;
    }

    /**
     * All steps completed, every batch material verified (and, when dispensed,
     * within tolerance), every required equipment verified and line clearance
     * approved. Guards built in later phases (IPC) are appended here.
     */
    public function manufacturingCompleted(Batch $batch): bool
    {
        return $this->stepsCompleted($batch)
            && $this->materialsVerified($batch)
            && $this->equipmentVerified($batch)
            && $this->lineClearanceApproved($batch);
    }

    public function materialsVerified(Batch $batch): bool
    {
        foreach ($batch->materials as $material) {
            if ($material->verification_status !== BatchMaterial::VERIFICATION_VERIFIED) {
                return false;
            }

            if ($material->actual_quantity !== null && $material->difference_pct !== null
                && abs((float) $material->difference_pct) > (float) $material->tolerance) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every required equipment must be verified AND its underlying state re-checked
     * server-side (active, qualified, calibration valid) so a forged flag cannot
     * bypass the guard.
     */
    public function equipmentVerified(Batch $batch): bool
    {
        foreach ($batch->equipment as $batchEquipment) {
            if ($batchEquipment->verification_status !== BatchEquipment::VERIFICATION_VERIFIED) {
                return false;
            }

            $equipment = $batchEquipment->equipment;
            if (! $equipment || ! $equipment->is_active) {
                return false;
            }

            if ($equipment->qualification_status !== Equipment::QUALIFIED) {
                return false;
            }

            if (! $equipment->isCalibrationValid()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Line clearance must exist and be approved. Never trusts the status flag
     * alone: the checklist values and the confirm/verify stamps are re-checked
     * server-side so a forged status cannot bypass the guard.
     */
    public function lineClearanceApproved(Batch $batch): bool
    {
        $clearance = $batch->lineClearance;
        if (! $clearance) {
            return false;
        }

        if ($clearance->status !== LineClearance::STATUS_APPROVED) {
            return false;
        }

        if ($clearance->confirmed_by === null || $clearance->confirmed_at === null
            || $clearance->verified_by === null || $clearance->verified_at === null) {
            return false;
        }

        return $clearance->isCompleteChecklist();
    }

    /**
     * QC → QA review gate. Every recorded result must be a real, accepted
     * outcome: an actual value exists, the status is PASS and the review is
     * complete. A reviewed FAIL (or reviewed-but-pending) result can never
     * satisfy the guard.
     */
    public function qcPassed(Batch $batch): bool
    {
        $results = $batch->qcResults;
        if ($results->isEmpty()) {
            return false;
        }

        foreach ($results as $result) {
            if ($result->reviewed_by === null || $result->reviewed_at === null) {
                return false;
            }

            if (trim((string) $result->result_value) === '') {
                return false;
            }

            if ($result->status !== QcResult::STATUS_PASS) {
                return false;
            }
        }

        return $batch->deviations()->where('status', '!=', Deviation::STATUS_CLOSED)->count() === 0
            && $this->ipcPassed($batch);
    }

    /**
     * Required In-Process Controls must be complete for every step that
     * defines them: each required parameter must have a recorded PASS with an
     * actual value. Additionally ANY recorded IPC with a FAIL result blocks the
     * transition — a FAIL is a historical record that cannot be erased or
     * manually flipped to PASS to bypass the guard.
     */
    public function ipcPassed(Batch $batch): bool
    {
        foreach ($batch->workflowSteps as $step) {
            foreach ($step->ipc_requirements ?? [] as $requirement) {
                $parameter = $requirement['parameter'] ?? null;
                if ($parameter === null) {
                    continue;
                }

                $recorded = $batch->ipcControls()
                    ->where('workflow_step_id', $step->id)
                    ->where('parameter', $parameter)
                    ->whereNotNull('actual_value')
                    ->where('result', IpcControl::RESULT_PASS)
                    ->exists();

                if (! $recorded) {
                    return false;
                }
            }
        }

        return $batch->ipcControls()->where('result', IpcControl::RESULT_FAIL)->doesntExist();
    }

    public function qaSignature(Batch $batch): bool
    {
        return $batch->signatures()->where('signature_type', ElectronicSignature::TYPE_APPROVAL)->exists();
    }

    /**
     * QA Review → Approved gate (P7). The approval is only possible after a
     * complete Batch Review: an approved review record must exist whose
     * server-side summary was computed (checked_at) with every critical flag
     * true, the acting user must be QA (server-side, so the Administrator can
     * never approve), and an approval electronic signature must be present.
     */
    public function batchReviewCompleted(Batch $batch): bool
    {
        $user = auth()->user();
        if (! $user || ! $user->hasRole('qa')) {
            return false;
        }

        $review = $batch->review;
        if (! $review || $review->status !== BatchReview::STATUS_APPROVED) {
            return false;
        }

        $summary = $review->review_summary;
        if (! is_array($summary) || empty($summary['all_ok']) || empty($summary['checked_at'])) {
            return false;
        }

        $critical = [
            'materials_ok', 'equipment_ok', 'steps_ok', 'ipc_ok',
            'qc_ok', 'deviations_ok', 'audit_ok', 'reconciliation_ok',
        ];
        foreach ($critical as $flag) {
            if (($summary['flags'][$flag] ?? false) !== true) {
                return false;
            }
        }

        return $this->qaSignature($batch);
    }

    private function guardMethod(string $guard): \Closure
    {
        return match ($guard) {
            'batch_ready' => fn ($batch) => $this->batchReady($batch),
            'manufacturing_completed' => fn ($batch) => $this->manufacturingCompleted($batch),
            'qc_passed' => fn ($batch) => $this->qcPassed($batch),
            'qa_signature' => fn ($batch) => $this->qaSignature($batch),
            'batch_review_completed' => fn ($batch) => $this->batchReviewCompleted($batch),
            default => fn () => true,
        };
    }

    private function guardMessage(string $guard): string
    {
        return match ($guard) {
            'batch_ready' => 'بيانات المنتج/الكمية/تاريخ التصنيع مطلوبة قبل البدء',
            'manufacturing_completed' => 'يجب إكمال كل خطوات العمل، والتحقق من المواد والمعدات، واعتماد جاهزية الخط (Line Clearance) أولاً',
            'qc_passed' => 'يلزم أن تكون جميع نتائج QC بقيم فعلية، بحالة ناجحة (PASS) ومراجعة — أي نتيجة فاشلة (حتى لو رُوجعت) تمنع الانتقال، مع اكتمال ضوابط IPC المطلوبة بدون أي نتيجة فاشلة، وبدون انحراف مفتوح',
            'qa_signature' => 'يلزم توقيع إلكتروني للاعتماد',
            'batch_review_completed' => 'يلزم اكتمال مراجعة Batch (كل الفحوصات ناجحة) وتوقيع إلكتروني من QA قبل الاعتماد',
            default => 'الشرط غير محقق',
        };
    }
}
