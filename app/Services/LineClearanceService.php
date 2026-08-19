<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\LineClearance;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LineClearanceService
{
    public function __construct(private readonly AuditTrailService $audit) {}

    /**
     * Operator confirmation: records the checklist with real values and stamps
     * confirmed_by/confirmed_at. Requires every required item to be checked.
     */
    public function confirm(Batch $batch, array $data, User $user): LineClearance
    {
        if (! $user->hasRole('operator')) {
            throw new \RuntimeException('تأكيد جاهزية الخط متاح لدور المشغّل فقط');
        }

        $items = $data['items'];
        $allowed = array_column(LineClearance::defaultChecklist(), 'key');

        if (count(array_diff($items, $allowed)) > 0) {
            throw new \RuntimeException('قائمة التحقق تحتوي عناصر غير معروفة');
        }

        if (count(array_diff($allowed, $items)) > 0) {
            throw new \RuntimeException('قائمة التحقق غير مكتملة — يجب تأكيد كل العناصر المطلوبة');
        }

        return DB::transaction(function () use ($batch, $items, $user) {
            $checklist = array_map(fn (array $item) => [
                'key' => $item['key'],
                'label' => $item['label'],
                'checked' => in_array($item['key'], $items, true),
            ], LineClearance::defaultChecklist());

            $clearance = LineClearance::updateOrCreate(
                ['batch_id' => $batch->id],
                [
                    'checklist' => $checklist,
                    'status' => LineClearance::STATUS_CONFIRMED,
                    'confirmed_by' => $user->id,
                    'confirmed_at' => now(),
                ],
            );
            $this->audit->record($clearance, 'line_clearance_confirm', 'تم تأكيد جاهزية الخط من قبل المشغل');

            return $clearance;
        });
    }

    /**
     * QA approval/verification: re-checks the actual checklist values server-side,
     * never relying on the status flag alone, then stamps verified_by/verified_at.
     */
    public function verify(Batch $batch, array $data, User $user): LineClearance
    {
        if (! $user->hasRole('qa')) {
            throw new \RuntimeException('اعتماد جاهزية الخط متاح لدور ضمان الجودة فقط');
        }

        $clearance = $batch->lineClearance;
        if (! $clearance || $clearance->status !== LineClearance::STATUS_CONFIRMED) {
            throw new \RuntimeException('يجب تأكيد Line Clearance من المشغل قبل اعتماد QA');
        }

        if (! $clearance->isCompleteChecklist()) {
            throw new \RuntimeException('قائمة التحقق غير مكتملة — لا يمكن اعتماد Line Clearance');
        }

        return DB::transaction(function () use ($clearance, $data, $user) {
            $clearance->update([
                'status' => LineClearance::STATUS_APPROVED,
                'verified_by' => $user->id,
                'verified_at' => now(),
                'remarks' => $data['remarks'] ?? null,
            ]);
            $this->audit->record($clearance, 'line_clearance_verify', 'تم اعتماد جاهزية الخط من قبل QA');

            return $clearance;
        });
    }
}
