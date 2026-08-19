<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchMaterial;
use App\Models\BatchStepExecution;
use App\Models\Deviation;
use App\Models\ElectronicSignature;
use App\Models\IpcControl;
use App\Models\QcResult;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deviation lifecycle — Created → Investigation → Resolution → Review → Closure.
 *
 * Every stage is documented in data (investigation_notes, resolution_notes,
 * review_notes) and reflected in the status. No stage can be skipped and no
 * deviation can jump directly to closed. The reviewer and closer are stamped
 * server-side from the authenticated user and current time, never from the
 * request. No deviation is created automatically from OOS / IPC FAIL / material
 * tolerance failures.
 */
class DeviationService
{
    private const SOURCE_TYPES = [
        Batch::class, BatchStepExecution::class, IpcControl::class, QcResult::class, BatchMaterial::class,
    ];

    /** Roles allowed to review and close deviations (QA-only, per approved design). */
    private const REVIEWER_ROLES = ['qa'];

    public function __construct(
        private readonly AuditTrailService $audit,
        private readonly ElectronicSignatureService $signatures,
    ) {}

    public function create(?Batch $batch, array $data, User $user): Deviation
    {
        return DB::transaction(function () use ($batch, $data, $user) {
            [$relatableType, $relatableId] = $this->resolveSource($data, $batch);
            $batch = $this->effectiveBatch($batch, $relatableType, $relatableId);

            $deviation = Deviation::create([
                'deviation_code' => $this->nextCode(),
                'batch_id' => $batch?->id,
                'title' => $data['title'],
                'description' => $data['description'],
                'severity' => $data['severity'],
                'status' => Deviation::STATUS_OPEN,
                'reported_by' => $user->id,
                'reported_at' => now(),
                'relatable_type' => $relatableType,
                'relatable_id' => $relatableId,
            ]);
            $this->audit->record($deviation, 'deviation_created', 'تم تسجيل انحراف جديد');
            Log::info('deviation.created', ['id' => $deviation->id]);

            return $deviation;
        });
    }

    public function investigate(Deviation $deviation, string $notes, User $user): Deviation
    {
        if ($deviation->status !== Deviation::STATUS_OPEN
            && $deviation->status !== Deviation::STATUS_UNDER_INVESTIGATION) {
            throw new \RuntimeException('لا يمكن توثيق التحقيق في هذه المرحلة');
        }

        return DB::transaction(function () use ($deviation, $notes) {
            $deviation->update([
                'status' => Deviation::STATUS_UNDER_INVESTIGATION,
                'investigation_notes' => $notes,
            ]);
            $this->audit->record($deviation, 'investigation_updated', 'توثيق التحقيق في الانحراف');

            return $deviation->fresh();
        });
    }

    public function resolve(Deviation $deviation, string $notes, User $user): Deviation
    {
        if ($deviation->status !== Deviation::STATUS_OPEN
            && $deviation->status !== Deviation::STATUS_UNDER_INVESTIGATION) {
            throw new \RuntimeException('لا يمكن تسجيل الحل في هذه المرحلة');
        }

        return DB::transaction(function () use ($deviation, $notes, $user) {
            $deviation->update([
                'status' => Deviation::STATUS_RESOLVED,
                'resolution_notes' => $notes,
                'resolved_by' => $user->id,
                'resolved_at' => now(),
            ]);
            $this->audit->record($deviation, 'resolution_recorded', 'تسجيل الحل للانحراف');

            return $deviation->fresh();
        });
    }

    public function review(Deviation $deviation, string $notes, User $user): Deviation
    {
        if ($deviation->status !== Deviation::STATUS_RESOLVED) {
            throw new \RuntimeException('يجب تسجيل الحل قبل مراجعة الانحراف');
        }

        $this->assertReviewer($user);

        return DB::transaction(function () use ($deviation, $notes, $user) {
            $deviation->update([
                'status' => Deviation::STATUS_REVIEWED,
                'review_notes' => $notes,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);
            $this->audit->record($deviation, 'deviation_reviewed', 'مراجعة الانحراف');

            return $deviation->fresh();
        });
    }

    /**
     * QA-only closure. For batch-linked deviations a contextual
     * deviation_closure electronic signature is recorded via
     * ElectronicSignatureService (password re-verification included) inside the
     * same transaction. Deviations without a batch have no batch context to
     * sign against and are closed as before.
     */
    public function close(Deviation $deviation, User $user, ?string $password = null, ?string $purpose = null, ?string $ipAddress = null): Deviation
    {
        if ($deviation->status !== Deviation::STATUS_REVIEWED) {
            throw new \RuntimeException('لا يمكن إغلاق الانحراف قبل اكتمال التحقيق والحل والمراجعة');
        }

        $this->assertReviewer($user);

        if (trim((string) $deviation->investigation_notes) === '') {
            throw new \RuntimeException('يلزم توثيق التحقيق قبل الإغلاق');
        }

        if (trim((string) $deviation->resolution_notes) === '') {
            throw new \RuntimeException('يلزم تسجيل الحل قبل الإغلاق');
        }

        if ($deviation->reviewed_by === null || $deviation->reviewed_at === null) {
            throw new \RuntimeException('يلزم إكمال المراجعة قبل الإغلاق');
        }

        $this->assertRelatableExists($deviation);

        return DB::transaction(function () use ($deviation, $user, $password, $purpose, $ipAddress) {
            $deviation->update([
                'status' => Deviation::STATUS_CLOSED,
                'closed_by' => $user->id,
                'closed_at' => now(),
            ]);
            $this->audit->record($deviation, 'deviation_closed', 'إغلاق الانحراف');

            if ($deviation->batch_id !== null) {
                $batch = Batch::find($deviation->batch_id);
                if ($batch) {
                    $this->signatures->create(
                        ElectronicSignature::TYPE_DEVIATION_CLOSURE,
                        $deviation,
                        $batch,
                        $user,
                        (string) $password,
                        $purpose,
                        $ipAddress,
                    );
                }
            }

            Log::info('deviation.closed', ['id' => $deviation->id]);

            return $deviation->fresh();
        });
    }

    /**
     * Closure requires the linked source (when present) to still exist and, for
     * batch-scoped sources, to belong to the same batch. Batch-level deviations
     * without a source are allowed.
     */
    private function assertRelatableExists(Deviation $deviation): void
    {
        if ($deviation->relatable_type === null) {
            return;
        }

        $source = $deviation->relatable;
        if (! $source) {
            throw new \RuntimeException('المصدر المرتبط بالانحراف غير موجود');
        }

        if ($deviation->batch_id !== null) {
            $sourceBatchId = $deviation->relatable_type === Batch::class ? $source->id : $source->batch_id;
            if ((int) $sourceBatchId !== (int) $deviation->batch_id) {
                throw new \RuntimeException('المصدر المرتبط لا يخص نفس السجل');
            }
        }
    }

    private function assertReviewer(User $user): void
    {
        if (! $user->hasRole(self::REVIEWER_ROLES) || ! $user->hasPermission('deviations.manage')) {
            throw new \RuntimeException('غير مخول لهذه العملية — المطلوب دور ضمان الجودة');
        }
    }

    /**
     * Resolve the optional polymorphic source. The source must be a supported
     * entity and, when a batch is given, must belong to it.
     */
    private function resolveSource(array $data, ?Batch $batch): array
    {
        $type = $data['source_type'] ?? null;
        $id = $data['source_id'] ?? null;

        if ($type === null || $id === null || $id === '') {
            return [null, null];
        }

        if (! in_array($type, self::SOURCE_TYPES, true)) {
            throw new \RuntimeException('نوع المصدر المرتبط غير معروف');
        }

        $source = (new $type)->find((int) $id);
        if (! $source) {
            throw new \RuntimeException('المصدر المرتبط غير موجود');
        }

        if ($batch !== null) {
            $sourceBatchId = $type === Batch::class ? $source->id : $source->batch_id;
            if ($sourceBatchId !== null && (int) $sourceBatchId !== $batch->id) {
                throw new \RuntimeException('المصدر المحدد لا يخص هذا السجل');
            }
        }

        return [$type, (int) $id];
    }

    /**
     * Server-side source binding: a deviation linked to a batch-scoped source
     * must be attached to that same batch. When the user did not pick a batch
     * the source's own batch is adopted; when the picked batch conflicts with
     * the source's batch the request is rejected.
     */
    private function effectiveBatch(?Batch $batch, ?string $type, ?int $id): ?Batch
    {
        if ($type === null || $id === null) {
            return $batch;
        }

        $source = (new $type)->find($id);
        if (! $source) {
            throw new \RuntimeException('المصدر المرتبط غير موجود');
        }

        $sourceBatchId = $type === Batch::class ? $source->id : $source->batch_id;
        if ($sourceBatchId === null) {
            return $batch;
        }

        $sourceBatch = Batch::find($sourceBatchId);
        if (! $sourceBatch) {
            throw new \RuntimeException('السجل المرتبط بالمصدر غير موجود');
        }

        if ($batch !== null && $batch->id !== $sourceBatch->id) {
            throw new \RuntimeException('المصدر المحدد لا يخص السجل المختار');
        }

        return $sourceBatch;
    }

    private function nextCode(): string
    {
        $year = now()->format('Y');
        $last = Deviation::whereYear('created_at', $year)->count();

        return 'DEV-'.$year.'-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }
}
