<?php

namespace App\Services;

use App\Models\AuditTrail;
use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Models\BatchMaterial;
use App\Models\BatchReconciliation;
use App\Models\BatchStepExecution;
use App\Models\Deviation;
use App\Models\Equipment;
use App\Models\IpcControl;
use App\Models\LineClearance;
use App\Models\QcResult;
use App\Models\WorkflowStep;

/**
 * Batch Review — computing batch readiness for QA approval from actual system
 * data, never from user-entered checkboxes.
 *
 * Every flag (materials, equipment, steps, IPC, QC, deviations, audit,
 * reconciliation) is recomputed server-side from the underlying records. The
 * result is a snapshot (review_summary) captured at review time; the source of
 * truth stays in the tables. QA can only approve or reject — it can never
 * change a computed result.
 */
class BatchReviewService
{
    public function __construct(private readonly ReconciliationService $reconciliation) {}

    public function compute(Batch $batch): array
    {
        $sections = [
            'materials' => $this->materials($batch),
            'equipment' => $this->equipment($batch),
            'steps' => $this->steps($batch),
            'ipc' => $this->ipc($batch),
            'qc' => $this->qc($batch),
            'deviations' => $this->deviations($batch),
            'audit' => $this->audit($batch),
            'reconciliation' => $this->reconciliation($batch),
        ];

        $flags = [];
        foreach ($sections as $key => $section) {
            $flags[$key.'_ok'] = $section['ok'];
        }

        return [
            'flags' => $flags,
            'all_ok' => ! in_array(false, $flags, true),
            'details' => $sections,
            'checked_at' => now()->toDateTimeString(),
            'checked_by' => auth()->id(),
            'batch_status' => $batch->status,
        ];
    }

    private function materials(Batch $batch): array
    {
        $ok = true;
        $reasons = [];
        $items = [];

        if ($batch->materials->isEmpty()) {
            $ok = false;
            $reasons[] = 'لا توجد مواد مرتبطة بالتشغيلة';
        }

        foreach ($batch->materials as $material) {
            $label = trim(($material->rawMaterial?->name ?? 'مادة غير معروفة').' (لوت: '.($material->lot_number ?? '—').')');
            $itemOk = true;
            $itemReasons = [];

            if ($material->verification_status !== BatchMaterial::VERIFICATION_VERIFIED) {
                $itemOk = false;
                $itemReasons[] = $material->verification_status === BatchMaterial::VERIFICATION_REJECTED ? 'مرفوضة' : 'غير محققة';
            }

            $rm = $material->rawMaterial;
            if (! $rm) {
                $itemOk = false;
                $itemReasons[] = 'المادة الخام المرتبطة غير موجودة';
            } else {
                if (! $rm->is_active) {
                    $itemOk = false;
                    $itemReasons[] = 'المادة الخام غير نشطة';
                }
                if ($rm->expiry_date && $rm->expiry_date->lt(now()->startOfDay())) {
                    $itemOk = false;
                    $itemReasons[] = 'المادة منتهية الصلاحية';
                }
                if (trim((string) $material->lot_number) === '' || $material->lot_number !== $rm->lot_number) {
                    $itemOk = false;
                    $itemReasons[] = 'رقم اللوت غير صالح أو لا يطابق المادة';
                }
            }

            if ($material->actual_quantity === null || $material->dispensed_at === null) {
                $itemOk = false;
                $itemReasons[] = 'لم يتم الصرف بعد';
            } elseif ($material->tolerance !== null
                && abs((float) $material->difference_pct) > (float) $material->tolerance) {
                $itemOk = false;
                $itemReasons[] = 'الفرق خارج التسامح المسموح';
            }

            if (! $itemOk) {
                $ok = false;
                $reasons[] = $label.': '.implode('، ', $itemReasons);
            }
            $items[] = ['label' => $label, 'ok' => $itemOk, 'reason' => $itemReasons ? implode('، ', $itemReasons) : null];
        }

        return ['ok' => $ok, 'reasons' => $reasons, 'items' => $items];
    }

    private function equipment(Batch $batch): array
    {
        $ok = true;
        $reasons = [];
        $items = [];

        if ($batch->equipment->isEmpty()) {
            $ok = false;
            $reasons[] = 'لا توجد معدات مرتبطة بالتشغيلة';
        }

        foreach ($batch->equipment as $batchEquipment) {
            $equipment = $batchEquipment->equipment;
            $label = trim(($equipment?->name ?? 'معدة غير معروفة').' ('.($equipment?->code ?? '—').')');
            $itemOk = true;
            $itemReasons = [];

            if ($batchEquipment->verification_status !== BatchEquipment::VERIFICATION_VERIFIED) {
                $itemOk = false;
                $itemReasons[] = $batchEquipment->verification_status === BatchEquipment::VERIFICATION_REJECTED ? 'مرفوضة' : 'غير محققة';
            }

            if (! $equipment) {
                $itemOk = false;
                $itemReasons[] = 'المعدة المرتبطة غير موجودة';
            } else {
                if (! $equipment->is_active) {
                    $itemOk = false;
                    $itemReasons[] = 'المعدة غير نشطة';
                }
                if ($equipment->qualification_status !== Equipment::QUALIFIED) {
                    $itemOk = false;
                    $itemReasons[] = 'المعدة غير مؤهلة';
                }
                if (! $equipment->isCalibrationValid()) {
                    $itemOk = false;
                    $itemReasons[] = 'معايرة المعدة غير سارية';
                }
            }

            if (! $itemOk) {
                $ok = false;
                $reasons[] = $label.': '.implode('، ', $itemReasons);
            }
            $items[] = ['label' => $label, 'ok' => $itemOk, 'reason' => $itemReasons ? implode('، ', $itemReasons) : null];
        }

        return ['ok' => $ok, 'reasons' => $reasons, 'items' => $items];
    }

    private function steps(Batch $batch): array
    {
        $ok = true;
        $reasons = [];
        $items = [];

        if ($batch->workflowSteps->isEmpty()) {
            $ok = false;
            $reasons[] = 'لا توجد خطوات عمل';
        }

        foreach ($batch->workflowSteps as $step) {
            $itemOk = true;
            $itemReasons = [];
            $label = 'الخطوة '.$step->step_number.'. '.$step->name;

            if ($step->status !== WorkflowStep::STATUS_COMPLETED) {
                $itemOk = false;
                $itemReasons[] = 'الخطوة غير مكتملة';
            }

            $within = $step->executions
                ->where('validation_status', BatchStepExecution::VALIDATION_WITHIN)
                ->where('batch_id', $batch->id)
                ->first();

            if (! $within) {
                $itemOk = false;
                $itemReasons[] = 'لا يوجد تنفيذ ناجح ضمن الحدود مربوط بهذه التشغيلة';
            }

            $oos = $step->executions
                ->where('validation_status', BatchStepExecution::VALIDATION_OOS)
                ->where('batch_id', $batch->id)
                ->first();

            if ($oos) {
                $itemOk = false;
                $itemReasons[] = 'يوجد تنفيذ خارج الحدود (OOS) يمنع الاعتماد';
            }

            if (! $itemOk) {
                $ok = false;
                $reasons[] = $label.': '.implode('، ', $itemReasons);
            }
            $items[] = ['label' => $label, 'ok' => $itemOk, 'reason' => $itemReasons ? implode('، ', $itemReasons) : null];
        }

        return ['ok' => $ok, 'reasons' => $reasons, 'items' => $items];
    }

    private function ipc(Batch $batch): array
    {
        $ok = true;
        $reasons = [];
        $items = [];

        foreach ($batch->workflowSteps as $step) {
            foreach ($step->ipc_requirements ?? [] as $requirement) {
                $parameter = $requirement['parameter'] ?? null;
                if ($parameter === null) {
                    continue;
                }

                $label = 'الخطوة '.$step->step_number.' — '.$parameter;
                $record = $batch->ipcControls
                    ->where('workflow_step_id', $step->id)
                    ->where('parameter', $parameter)
                    ->first();

                $itemOk = $record !== null && $record->actual_value !== null && $record->result === IpcControl::RESULT_PASS;

                if (! $itemOk) {
                    $ok = false;
                    $reasons[] = $label.': الضابط غير مسجل بنتيجة ناجحة وقيمة فعلية';
                }
                $items[] = ['label' => $label, 'ok' => $itemOk, 'reason' => $itemOk ? null : 'مفقود أو فاشل — يلزم تسجيل PASS بقيمة فعلية'];
            }
        }

        foreach ($batch->ipcControls as $control) {
            if ($control->result === IpcControl::RESULT_FAIL) {
                $ok = false;
                $reasons[] = 'ضابط فاشل: '.$control->parameter.' ('.($control->workflowStep?->name ?? 'مستوى التشغيلة').')';
                $items[] = ['label' => 'ضابط فاشل: '.$control->parameter, 'ok' => false, 'reason' => 'أي نتيجة FAIL تمنع الاعتماد ولا يمكن تحويلها يدوياً'];
            }
        }

        return ['ok' => $ok, 'reasons' => array_values(array_unique($reasons)), 'items' => $items];
    }

    private function qc(Batch $batch): array
    {
        $ok = true;
        $reasons = [];
        $items = [];

        $results = $batch->qcResults;

        if ($results->isEmpty()) {
            $ok = false;
            $reasons[] = 'لا توجد نتائج فحص جودة';
        }

        foreach ($results as $result) {
            $itemOk = true;
            $itemReasons = [];

            if (trim((string) $result->result_value) === '') {
                $itemOk = false;
                $itemReasons[] = 'لا توجد قيمة فعلية للنتيجة';
            }
            if ($result->status !== QcResult::STATUS_PASS) {
                $itemOk = false;
                $itemReasons[] = 'النتيجة غير ناجحة (FAIL)';
            }
            if ($result->reviewed_by === null || $result->reviewed_at === null) {
                $itemOk = false;
                $itemReasons[] = 'النتيجة غير مراجعة';
            }

            if (! $itemOk) {
                $ok = false;
                $reasons[] = $result->test_name.': '.implode('، ', $itemReasons);
            }
            $items[] = ['label' => $result->test_name, 'ok' => $itemOk, 'reason' => $itemReasons ? implode('، ', $itemReasons) : null];
        }

        foreach ($batch->snapshot['qc_requirements'] ?? [] as $requirement) {
            $testName = $requirement['test_name'] ?? null;
            if ($testName === null) {
                continue;
            }

            $covered = $results->first(fn (QcResult $result) => trim((string) $result->test_name) === trim((string) $testName));

            if (! $covered) {
                $ok = false;
                $reasons[] = 'الفحص المطلوب غير مسجل: '.$testName;
                $items[] = ['label' => 'مطلوب: '.$testName, 'ok' => false, 'reason' => 'الفحص غير مسجل ضمن نتائج QC'];
            }
        }

        return ['ok' => $ok, 'reasons' => array_values(array_unique($reasons)), 'items' => $items];
    }

    private function deviations(Batch $batch): array
    {
        $ok = true;
        $reasons = [];
        $items = [];

        foreach ($batch->deviations as $deviation) {
            $itemOk = true;
            $itemReasons = [];
            $label = $deviation->deviation_code.' — '.$deviation->title;

            if ($deviation->severity === Deviation::SEVERITY_CRITICAL && $deviation->status !== Deviation::STATUS_CLOSED) {
                $itemOk = false;
                $itemReasons[] = 'انحراف حر غير مغلق';
            }

            if (in_array($deviation->status, [
                Deviation::STATUS_OPEN,
                Deviation::STATUS_UNDER_INVESTIGATION,
                Deviation::STATUS_RESOLVED,
                Deviation::STATUS_REVIEWED,
            ], true)) {
                $itemOk = false;
                $itemReasons[] = 'الانحراف لم يُغلق بعد (الحالة: '.$deviation->status.')';
            }

            if ($deviation->status === Deviation::STATUS_CLOSED
                && ($deviation->reviewed_by === null || $deviation->closed_by === null)) {
                $itemOk = false;
                $itemReasons[] = 'الانحراف مغلق دون توثيق المراجعة والإغلاق';
            }

            if (! $itemOk) {
                $ok = false;
                $reasons[] = $label.': '.implode('، ', $itemReasons);
            }
            $items[] = ['label' => $label, 'ok' => $itemOk, 'reason' => $itemReasons ? implode('، ', $itemReasons) : null];
        }

        return ['ok' => $ok, 'reasons' => $reasons, 'items' => $items];
    }

    /**
     * Minimal critical audit set. Each required domain event must have been
     * recorded in the audit trail; optional events never block the review.
     */
    private function audit(Batch $batch): array
    {
        $groups = [];

        $add = function (string $type, string $action, array $ids) use (&$groups): void {
            $ids = array_values(array_unique(array_map(
                static fn ($id) => (int) $id,
                array_filter($ids, static fn ($id) => $id !== null)
            )));
            if (empty($ids)) {
                return;
            }
            $groups[] = ['type' => $type, 'action' => $action, 'ids' => $ids];
        };

        $add(Batch::class, 'create', [$batch->id]);

        $add(BatchMaterial::class, 'material_verify', $batch->materials
            ->where('verification_status', BatchMaterial::VERIFICATION_VERIFIED)
            ->pluck('id')
            ->all());

        $add(BatchMaterial::class, 'material_dispense', $batch->materials
            ->filter(fn (BatchMaterial $material) => $material->dispensed_at !== null)
            ->pluck('id')
            ->all());

        $add(BatchEquipment::class, 'equipment_verify', $batch->equipment
            ->where('verification_status', BatchEquipment::VERIFICATION_VERIFIED)
            ->pluck('id')
            ->all());

        $clearance = $batch->lineClearance;
        if ($clearance && $clearance->status === LineClearance::STATUS_APPROVED) {
            $add(LineClearance::class, 'line_clearance_verify', [$clearance->id]);
        }

        $add(BatchStepExecution::class, 'step_execute', $batch->stepExecutions
            ->where('validation_status', BatchStepExecution::VALIDATION_WITHIN)
            ->pluck('id')
            ->all());

        $add(IpcControl::class, 'ipc_record', $batch->ipcControls->pluck('id')->all());

        $add(QcResult::class, 'qc_review', $batch->qcResults
            ->filter(fn (QcResult $result) => $result->reviewed_by !== null && $result->reviewed_at !== null)
            ->pluck('id')
            ->all());

        $add(Deviation::class, 'deviation_closed', $batch->deviations
            ->where('status', Deviation::STATUS_CLOSED)
            ->pluck('id')
            ->all());

        $found = [];
        foreach ($groups as $group) {
            $key = $group['type'].'|'.$group['action'];
            $found[$key] = AuditTrail::where('entity_type', $group['type'])
                ->whereIn('entity_id', $group['ids'])
                ->where('action', $group['action'])
                ->count();
        }

        $ok = true;
        $reasons = [];
        $items = [];
        foreach ($groups as $group) {
            $key = $group['type'].'|'.$group['action'];
            $count = $found[$key] ?? 0;
            $required = count($group['ids']);
            $itemOk = $count >= $required;

            if (! $itemOk) {
                $ok = false;
                $reasons[] = 'حدث تدقيق مفقود: '.$group['action'].' ('.$required.' مطلوب / '.$count.' موجود)';
            }
            $items[] = ['label' => 'التدقيق: '.$group['action'], 'ok' => $itemOk, 'reason' => $itemOk ? null : ($required - $count).' حدث مفقود'];
        }

        return ['ok' => $ok, 'reasons' => $reasons, 'items' => $items];
    }

    private function reconciliation(Batch $batch): array
    {
        $reconcile = $batch->reconciliation;

        $hasQuantityData = $batch->stepExecutions
            ->filter(fn (BatchStepExecution $execution) => $execution->input_quantity !== null || $execution->output_quantity !== null)
            ->isNotEmpty()
            || $batch->materials
                ->filter(fn (BatchMaterial $material) => $material->actual_quantity !== null)
                ->isNotEmpty();

        if ($reconcile === null) {
            if ($hasQuantityData) {
                return ['ok' => false, 'reasons' => ['الموازنة مطلوبة نظراً لوجود كميات مدخلة/مخرجة أو صرف مواد — لم تُسجل بعد'], 'items' => []];
            }

            return ['ok' => true, 'reasons' => [], 'items' => []];
        }

        if (! $this->reconciliation->verify($reconcile)) {
            return ['ok' => false, 'reasons' => ['بيانات الموازنة لا تطابق الحساب الخادمي — يُرفض الاعتماد'], 'items' => [
                ['label' => 'موازنة التشغيلة', 'ok' => false, 'reason' => 'الفرق/النسبة/النتيجة المحفوظة لا تطابق الحساب الخادمي'],
            ]];
        }

        if ($reconcile->result !== BatchReconciliation::RESULT_ACCEPTABLE) {
            return ['ok' => false, 'reasons' => ['الموازنة خارج الحدود (FLAGGED) — الفرق '.$reconcile->difference.' ('.$reconcile->difference_pct.'%) يتجاوز التسامح '.$reconcile->allowed_tolerance.'%'], 'items' => [
                ['label' => 'موازنة التشغيلة', 'ok' => false, 'reason' => 'النتيجة غير مقبولة (FLAGGED)'],
            ]];
        }

        return ['ok' => true, 'reasons' => [], 'items' => [
            ['label' => 'موازنة التشغيلة', 'ok' => true, 'reason' => 'الفرق '.$reconcile->difference_pct.'% ضمن التسامح '.$reconcile->allowed_tolerance.'%'],
        ]];
    }
}
