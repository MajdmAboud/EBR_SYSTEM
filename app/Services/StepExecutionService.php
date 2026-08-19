<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Models\BatchStepExecution;
use App\Models\Equipment;
use App\Models\User;
use App\Models\WorkflowStep;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Batch step execution — Process Parameter Validation / Acceptance Range Check.
 *
 * Every execution is recorded server-side. The validation_status is always
 * computed from the actual measured value against the step acceptance range
 * (never accepted from the request), OOS blocks the step without creating a
 * deviation automatically, steps must run in sequence, and any equipment used
 * must be bound to the batch and pass a full server-side state re-check.
 */
class StepExecutionService
{
    public function __construct(private readonly AuditTrailService $audit) {}

    public function execute(Batch $batch, WorkflowStep $step, array $data, User $user): BatchStepExecution
    {
        if (! $user->hasRole(['operator', 'qc', 'qa'])) {
            throw new \RuntimeException('غير مخول لتنفيذ خطوات التصنيع — دور مدير النظام لا ينفذ العمليات التشغيلية');
        }

        if ($step->batch_id !== $batch->id) {
            throw new \RuntimeException('الخطوة لا تخص هذه التشغيلة');
        }

        if ($batch->status !== Batch::STATUS_IN_PROGRESS) {
            throw new \RuntimeException('لا يمكن تنفيذ خطوة إلا أثناء تنفيذ السجل');
        }

        if ($step->status === WorkflowStep::STATUS_COMPLETED) {
            throw new \RuntimeException('لا يمكن إعادة تنفيذ خطوة مكتملة');
        }

        $this->assertSequence($batch, $step);

        $equipmentId = $data['equipment_id'] ?? null;
        if ($equipmentId !== null) {
            $this->assertEquipmentUsable($batch, (int) $equipmentId);
        }

        $validationStatus = $this->computeValidation($step, $data['actual_value'] ?? null);

        $execution = DB::transaction(function () use ($batch, $step, $data, $user, $equipmentId, $validationStatus) {
            $execution = BatchStepExecution::create([
                'batch_id' => $batch->id,
                'workflow_step_id' => $step->id,
                'executed_by' => $user->id,
                'started_at' => now(),
                'completed_at' => now(),
                'input_quantity' => $data['input_quantity'] ?? null,
                'output_quantity' => $data['output_quantity'] ?? null,
                'duration_minutes' => $data['duration_minutes'] ?? null,
                'temperature' => $data['temperature'] ?? null,
                'equipment_id' => $equipmentId,
                'actual_value' => $data['actual_value'] ?? null,
                'validation_status' => $validationStatus,
                'input_notes' => $data['input_notes'] ?? null,
                'output_notes' => $data['output_notes'] ?? null,
                'remarks' => $data['remarks'] ?? null,
            ]);

            if ($validationStatus === BatchStepExecution::VALIDATION_OOS) {
                $this->audit->record($execution, 'step_oos', 'قيمة القياس خارج حدود القبول — تم تسجيل الخطوة كخارج الحدود وإيقافها دون إنشاء انحراف تلقائي');
                Log::warning('workflow.step_oos', ['step_id' => $step->id, 'batch_id' => $batch->id, 'actual_value' => $data['actual_value'] ?? null]);

                return $execution;
            }

            $step->update([
                'status' => WorkflowStep::STATUS_COMPLETED,
                'performed_by' => $user->id,
                'performed_at' => now(),
                'remarks' => $data['remarks'] ?? null,
            ]);
            $this->audit->record($execution, 'step_execute', 'تم تنفيذ خطوة العمل ضمن حدود القبول');
            Log::info('workflow.step_executed', ['step_id' => $step->id, 'batch_id' => $batch->id]);

            return $execution;
        });

        if ($execution->validation_status === BatchStepExecution::VALIDATION_OOS) {
            throw new \RuntimeException('قيمة القياس خارج حدود القبول — تم إيقاف الخطوة دون إنشاء انحراف تلقائي');
        }

        return $execution;
    }

    /**
     * Steps must run in order: every earlier step needs a completed (within)
     * execution before the current step can be executed.
     */
    private function assertSequence(Batch $batch, WorkflowStep $step): void
    {
        $previous = $batch->workflowSteps()
            ->where('step_number', '<', $step->step_number)
            ->get();

        foreach ($previous as $previousStep) {
            $within = $previousStep->executions()
                ->where('validation_status', BatchStepExecution::VALIDATION_WITHIN)
                ->exists();

            if (! $within) {
                throw new \RuntimeException('يجب تنفيذ الخطوات السابقة بالترتيب قبل هذه الخطوة');
            }
        }
    }

    /**
     * The equipment must be bound to this batch, verified for this batch, and
     * its underlying state re-checked (active, qualified, calibration valid) so
     * a forged verification flag cannot bypass the check.
     */
    private function assertEquipmentUsable(Batch $batch, int $equipmentId): void
    {
        $equipment = Equipment::find($equipmentId);
        if (! $equipment) {
            throw new \RuntimeException('المعدة غير موجودة');
        }

        $batchEquipment = BatchEquipment::where('batch_id', $batch->id)
            ->where('equipment_id', $equipment->id)
            ->first();
        if (! $batchEquipment) {
            throw new \RuntimeException('المعدة غير مرتبطة بهذه التشغيلة');
        }

        if ($batchEquipment->verification_status !== BatchEquipment::VERIFICATION_VERIFIED) {
            throw new \RuntimeException('المعدة غير محققة ومعتمدة لهذه التشغيلة');
        }

        if (! $equipment->is_active) {
            throw new \RuntimeException('المعدة غير نشطة');
        }

        if ($equipment->qualification_status !== Equipment::QUALIFIED) {
            throw new \RuntimeException('المعدة غير مؤهلة (qualification_status)');
        }

        if (! $equipment->isCalibrationValid()) {
            throw new \RuntimeException('معايرة المعدة منتهية أو غير صالحة');
        }
    }

    /**
     * Acceptance Range Check: when the step defines an acceptance range the
     * actual measured value is required and must fall inside [min, max] to be
     * "within". Without a range the step is accepted as "within".
     */
    private function computeValidation(WorkflowStep $step, ?string $actualValue): string
    {
        $min = $step->acceptance_min;
        $max = $step->acceptance_max;

        if ($min === null && $max === null) {
            return BatchStepExecution::VALIDATION_WITHIN;
        }

        if ($actualValue === null || $actualValue === '') {
            throw new \RuntimeException('قيمة القياس الفعلية مطلوبة للتحقق من حدود القبول');
        }

        $value = (float) $actualValue;

        if ($min !== null && $value < (float) $min) {
            return BatchStepExecution::VALIDATION_OOS;
        }

        if ($max !== null && $value > (float) $max) {
            return BatchStepExecution::VALIDATION_OOS;
        }

        return BatchStepExecution::VALIDATION_WITHIN;
    }
}
