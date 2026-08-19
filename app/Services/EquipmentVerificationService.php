<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class EquipmentVerificationService
{
    public function __construct(private readonly AuditTrailService $audit) {}

    public function store(Batch $batch, array $data, User $user): BatchEquipment
    {
        $this->assertOperator($user);

        $equipment = Equipment::findOrFail($data['equipment_id']);
        if (! $equipment->is_active) {
            throw new \RuntimeException('المعدة غير نشطة ولا يمكن ربطها بالتشغيلة');
        }

        return DB::transaction(function () use ($batch, $data, $equipment) {
            $batchEquipment = BatchEquipment::create([
                'batch_id' => $batch->id,
                'equipment_id' => $equipment->id,
                'usage_date' => $data['usage_date'] ?? now()->toDateString(),
                'verification_status' => BatchEquipment::VERIFICATION_PENDING,
            ]);
            $this->audit->record($batchEquipment, 'equipment_add', 'تمت إضافة المعدة المطلوبة للتحقق');

            return $batchEquipment;
        });
    }

    /**
     * Run the full verification sequence: identity → active → qualification →
     * calibration validity → approved for batch use.
     */
    public function verify(BatchEquipment $batchEquipment, User $user): BatchEquipment
    {
        $this->assertOperator($user);

        $equipment = $batchEquipment->equipment;

        $reason = null;
        if (! $equipment) {
            $reason = 'المعدة غير موجودة';
        } elseif (! $equipment->is_active) {
            $reason = 'المعدة غير نشطة';
        } elseif ($equipment->qualification_status !== Equipment::QUALIFIED) {
            $reason = 'المعدة غير مؤهلة (qualification_status)';
        } elseif (! $equipment->isCalibrationValid()) {
            $reason = 'معايرة المعدة منتهية أو غير صالحة';
        }

        if ($reason !== null) {
            $this->reject($batchEquipment, $user, $reason);
            throw new \RuntimeException($reason);
        }

        return DB::transaction(function () use ($batchEquipment, $user) {
            $batchEquipment->update([
                'verification_status' => BatchEquipment::VERIFICATION_VERIFIED,
                'verified_by' => $user->id,
                'verified_at' => now(),
                'verification_notes' => null,
            ]);
            $this->audit->record($batchEquipment, 'equipment_verify', 'تم التحقق من المعدة واعتمادها للاستخدام في التشغيلة');

            return $batchEquipment;
        });
    }

    private function assertOperator(User $user): void
    {
        if (! $user->hasRole('operator')) {
            throw new \RuntimeException('هذه العملية متاحة لدور المشغّل فقط — مدير النظام لا يتحقق من المعدات');
        }
    }

    private function reject(BatchEquipment $batchEquipment, User $user, string $reason): void
    {
        DB::transaction(function () use ($batchEquipment, $user, $reason) {
            $batchEquipment->update([
                'verification_status' => BatchEquipment::VERIFICATION_REJECTED,
                'verified_by' => $user->id,
                'verified_at' => now(),
                'verification_notes' => $reason,
            ]);
            $this->audit->record($batchEquipment, 'equipment_reject', $reason);
        });
    }
}
