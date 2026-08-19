<?php

namespace App\Services;

use App\Models\AuditTrail;
use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Models\BatchMaterial;
use App\Models\BatchReview;
use App\Models\BatchStepExecution;
use App\Models\Deviation;
use App\Models\ElectronicSignature;
use App\Models\IpcControl;
use App\Models\LineClearance;
use App\Models\QcResult;

/**
 * Final Electronic Batch Record — the unified document that represents a batch
 * from creation to closure. It reads ONLY from the database and the immutable
 * creation snapshot (never from request data), loads every relation eagerly,
 * recomputes readiness server-side and builds the critical audit summary.
 */
class FinalBatchRecordService
{
    public function __construct(private readonly BatchReviewService $review) {}

    /**
     * Eager-load everything the final record renders in a fixed number of
     * queries (no N+1) and assemble the document payload.
     */
    public function document(Batch $batch): array
    {
        $batch->load([
            'product',
            'creator',
            'materials.rawMaterial',
            'materials.verifier',
            'materials.dispenser',
            'equipment.equipment',
            'equipment.verifier',
            'lineClearance.confirmer',
            'lineClearance.verifier',
            'workflowSteps.executions.equipment',
            'workflowSteps.executions.executor',
            'ipcControls.workflowStep',
            'ipcControls.performer',
            'qcResults.tester',
            'qcResults.reviewer',
            'deviations.reporter',
            'deviations.resolver',
            'deviations.reviewer',
            'deviations.closer',
            'review',
            'reconciliation',
            'signatures.user',
        ]);

        $summary = $this->review->compute($batch);

        return [
            'batch' => $batch,
            'summary' => $summary,
            'finalized' => $this->finalized($batch, $summary),
            'audit' => $this->auditSummary($batch),
        ];
    }

    /**
     * A Final Batch Record exists only when the review is complete, the batch
     * is approved/closed, the approval signature is present and every critical
     * flag is true. Otherwise the record is explicitly NOT FINALIZED.
     */
    public function finalized(Batch $batch, array $summary): array
    {
        $reasons = [];

        $review = $batch->review;
        if (! $review || $review->status !== BatchReview::STATUS_APPROVED) {
            $reasons[] = 'لم تكتمل مراجعة Batch باعتماد بعد';
        }

        if (! in_array($batch->status, [Batch::STATUS_APPROVED, Batch::STATUS_CLOSED], true)) {
            $reasons[] = 'حالة السجل لا تسمح باعتباره نهائياً';
        }

        $hasApprovalSignature = $batch->signatures->contains(
            fn (ElectronicSignature $signature) => $signature->signature_type === ElectronicSignature::TYPE_APPROVAL
        );
        if (! $hasApprovalSignature) {
            $reasons[] = 'لا يوجد توقيع اعتماد إلكتروني';
        }

        if (empty($summary['all_ok'])) {
            $reasons[] = 'الفحوصات الحرجة غير مكتملة';
        }

        return [
            'finalized' => count($reasons) === 0,
            'reasons' => $reasons,
        ];
    }

    /**
     * Critical audit trail summary for the batch. Only domain-critical events
     * are summarized (never the full trail); the full page stays behind the
     * audit.view permission.
     */
    public function auditSummary(Batch $batch): array
    {
        $groups = [
            ['label' => 'إنشاء السجل', 'type' => Batch::class, 'action' => 'create', 'ids' => collect([$batch->id])],
            ['label' => 'تغيير حالة السجل', 'type' => Batch::class, 'action' => 'status_change', 'ids' => collect([$batch->id])],
            ['label' => 'تحقق المواد', 'type' => BatchMaterial::class, 'action' => 'material_verify', 'ids' => $batch->materials->pluck('id')],
            ['label' => 'صرف المواد', 'type' => BatchMaterial::class, 'action' => 'material_dispense', 'ids' => $batch->materials->pluck('id')],
            ['label' => 'تحقق المعدات', 'type' => BatchEquipment::class, 'action' => 'equipment_verify', 'ids' => $batch->equipment->pluck('id')],
            ['label' => 'اعتماد جاهزية الخط', 'type' => LineClearance::class, 'action' => 'line_clearance_verify', 'ids' => $batch->lineClearance ? collect([$batch->lineClearance->id]) : collect()],
            ['label' => 'تنفيذ خطوات التصنيع', 'type' => BatchStepExecution::class, 'action' => 'step_execute', 'ids' => $batch->stepExecutions->pluck('id')],
            ['label' => 'الضوابط أثناء التشغيل', 'type' => IpcControl::class, 'action' => 'ipc_record', 'ids' => $batch->ipcControls->pluck('id')],
            ['label' => 'مراجعة نتائج QC', 'type' => QcResult::class, 'action' => 'qc_review', 'ids' => $batch->qcResults->pluck('id')],
            ['label' => 'إغلاق الانحرافات', 'type' => Deviation::class, 'action' => 'deviation_closed', 'ids' => $batch->deviations->where('status', Deviation::STATUS_CLOSED)->pluck('id')],
            ['label' => 'مراجعة Batch والاعتماد', 'type' => BatchReview::class, 'action' => 'batch_review_approved', 'ids' => $batch->review ? collect([$batch->review->id]) : collect()],
            ['label' => 'التوقيعات الإلكترونية', 'type' => ElectronicSignature::class, 'action' => 'sign', 'ids' => $batch->signatures->pluck('id')],
        ];

        $items = [];
        foreach ($groups as $group) {
            $ids = $group['ids']
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            if (count($ids) === 0) {
                $items[] = ['label' => $group['label'], 'required' => 0, 'found' => 0, 'ok' => true];

                continue;
            }

            $found = AuditTrail::where('entity_type', $group['type'])
                ->whereIn('entity_id', $ids)
                ->where('action', $group['action'])
                ->count();

            $items[] = ['label' => $group['label'], 'required' => count($ids), 'found' => $found, 'ok' => $found >= count($ids)];
        }

        return $items;
    }
}
