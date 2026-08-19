<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\IpcControl;
use App\Models\User;
use App\Models\WorkflowStep;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * In-Process Controls (IPC) — recording an in-process measurement/check and
 * comparing it against acceptance criteria.
 *
 * The result (pass/fail) is ALWAYS computed server-side from the actual value
 * against the acceptance range and is never accepted from the request. A FAIL
 * is kept as a historical record (no update/delete routes) and does NOT create
 * a deviation automatically; blocking happens in WorkflowService::ipcPassed().
 */
class IpcControlService
{
    public function __construct(private readonly AuditTrailService $audit) {}

    /**
     * Record an IPC for the given batch. When a workflow step is provided the
     * parameter must be one of the step's required IPCs and the acceptance
     * range is taken from that requirement (never from the request). Without a
     * step (batch-level IPC) the range may be supplied with the record.
     */
    public function record(Batch $batch, array $data, User $user): IpcControl
    {
        if (! $user->hasRole(['operator', 'qc'])) {
            throw new \RuntimeException('تسجيل ضوابط أثناء التشغيل متاح لدوري المشغّل والجودة فقط');
        }

        if ($batch->status !== Batch::STATUS_IN_PROGRESS) {
            throw new \RuntimeException('لا يمكن تسجيل ضابط أثناء التشغيل (IPC) إلا أثناء تنفيذ السجل');
        }

        $stepId = $data['workflow_step_id'] ?? null;
        $step = null;

        if ($stepId !== null) {
            $step = WorkflowStep::find((int) $stepId);
            if (! $step || $step->batch_id !== $batch->id) {
                throw new \RuntimeException('الخطوة المحددة لا تخص هذه التشغيلة');
            }

            $requirement = $this->findRequirement($step, $data['parameter']);
            if ($requirement === null) {
                throw new \RuntimeException('المعلمة غير مدرجة ضمن متطلبات هذه الخطوة');
            }

            $target = $requirement['target'] ?? null;
            $minValue = $requirement['min_value'] ?? null;
            $maxValue = $requirement['max_value'] ?? null;
        } else {
            $target = $data['target'] ?? null;
            $minValue = $data['min_value'] ?? null;
            $maxValue = $data['max_value'] ?? null;
        }

        $result = $this->computeResult($data['actual_value'] ?? null, $minValue, $maxValue);

        return DB::transaction(function () use ($batch, $step, $data, $user, $target, $minValue, $maxValue, $result) {
            $ipc = IpcControl::create([
                'batch_id' => $batch->id,
                'workflow_step_id' => $step?->id,
                'parameter' => $data['parameter'],
                'target' => $target,
                'min_value' => $minValue,
                'max_value' => $maxValue,
                'actual_value' => $data['actual_value'] ?? null,
                'result' => $result,
                'performed_by' => $user->id,
                'performed_at' => now(),
                'remarks' => $data['remarks'] ?? null,
            ]);

            $resultLabel = $result === IpcControl::RESULT_PASS ? 'ناجح' : 'فاشل';
            $stepContext = $step ? " — خطوة: {$step->name}" : '';
            $this->audit->record(
                $ipc,
                'ipc_record',
                "تسجيل ضابط أثناء التشغيل (IPC): {$data['parameter']} — النتيجة: {$resultLabel}{$stepContext}",
                [],
                ['result' => $result, 'actual_value' => $data['actual_value'] ?? null],
            );

            if ($result === IpcControl::RESULT_PASS) {
                Log::info('ipc.recorded', ['batch_id' => $batch->id, 'step_id' => $step?->id, 'parameter' => $data['parameter']]);
            } else {
                Log::warning('ipc.fail', ['batch_id' => $batch->id, 'step_id' => $step?->id, 'parameter' => $data['parameter'], 'actual_value' => $data['actual_value'] ?? null]);
            }

            return $ipc;
        });
    }

    private function findRequirement(WorkflowStep $step, string $parameter): ?array
    {
        foreach ($step->ipc_requirements ?? [] as $requirement) {
            if (($requirement['parameter'] ?? null) === $parameter) {
                return $requirement;
            }
        }

        return null;
    }

    /**
     * Acceptance Range Check: actual value inside [min, max] → PASS, outside →
     * FAIL. Without any acceptance criteria the control is recorded as PASS.
     */
    private function computeResult(?string $actualValue, $minValue, $maxValue): string
    {
        if ($minValue === null && $maxValue === null) {
            return IpcControl::RESULT_PASS;
        }

        if ($actualValue === null || $actualValue === '') {
            throw new \RuntimeException('القيمة الفعلية مطلوبة لمقارنتها بحدود القبول');
        }

        $value = (float) $actualValue;

        if ($minValue !== null && $value < (float) $minValue) {
            return IpcControl::RESULT_FAIL;
        }

        if ($maxValue !== null && $value > (float) $maxValue) {
            return IpcControl::RESULT_FAIL;
        }

        return IpcControl::RESULT_PASS;
    }
}
