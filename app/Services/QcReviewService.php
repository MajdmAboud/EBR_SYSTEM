<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\QcResult;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * QC Review — a QC result becomes part of the workflow only after it has been
 * reviewed by an authorized QC user. Review is recorded server-side
 * (reviewed_by/reviewed_at) and is never accepted from the request.
 */
class QcReviewService
{
    public function __construct(private readonly AuditTrailService $audit) {}

    public function review(Batch $batch, QcResult $result, User $user): QcResult
    {
        if ($result->batch_id !== $batch->id) {
            throw new \RuntimeException('النتيجة لا تخص هذه التشغيلة');
        }

        if ($batch->status !== Batch::STATUS_QC) {
            throw new \RuntimeException('لا يمكن مراجعة نتيجة فحص إلا أثناء مرحلة مراقبة الجودة');
        }

        if (! $user->hasRole('qc') || ! $user->hasPermission('batches.qc')) {
            throw new \RuntimeException('غير مخول لمراجعة نتائج الجودة — المتاح لدور مراقب الجودة فقط');
        }

        if ($result->reviewed_by !== null || $result->reviewed_at !== null) {
            throw new \RuntimeException('النتيجة مراجعة بالفعل');
        }

        return DB::transaction(function () use ($result, $user) {
            $result->update([
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);
            $this->audit->record($result, 'qc_review', 'مراجعة نتيجة فحص الجودة');
            Log::info('qc.result_reviewed', ['id' => $result->id, 'batch_id' => $result->batch_id]);

            return $result->fresh();
        });
    }
}
