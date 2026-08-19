<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\BatchMaterial;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MaterialVerificationService
{
    public function __construct(private readonly AuditTrailService $audit) {}

    public function store(Batch $batch, array $data, User $user): BatchMaterial
    {
        $this->assertOperator($user);

        return DB::transaction(function () use ($batch, $data) {
            $material = BatchMaterial::create([
                'batch_id' => $batch->id,
                'raw_material_id' => $data['raw_material_id'],
                'theoretical_quantity' => $data['theoretical_quantity'],
                'tolerance' => $data['tolerance'] ?? 0,
                'unit' => $data['unit'] ?? null,
                'lot_number' => $data['lot_number'] ?? null,
                'verification_status' => BatchMaterial::VERIFICATION_PENDING,
            ]);
            $this->audit->record($material, 'material_add', 'تمت إضافة المادة إلى التحضيرة للتحقق');

            return $material;
        });
    }

    public function verify(BatchMaterial $material, array $data, User $user): BatchMaterial
    {
        $this->assertOperator($user);

        $rm = $material->rawMaterial;

        if (! $rm || ! $rm->is_active) {
            $this->reject($material, $user, 'المادة الخام غير نشطة');
            throw new \RuntimeException('المادة الخام غير نشطة ولا يمكن التحقق منها');
        }

        if ($rm->expiry_date && $rm->expiry_date->lt(now()->startOfDay())) {
            $this->reject($material, $user, 'المادة منتهية الصلاحية');
            throw new \RuntimeException('تاريخ انتهاء المادة الخام قد مضى');
        }

        if ($data['lot_number'] !== $rm->lot_number) {
            $this->reject($material, $user, 'رقم اللوت لا يطابق لوت المادة الخام');
            throw new \RuntimeException('رقم اللوت المدخل لا يطابق لوت المادة الخام');
        }

        return DB::transaction(function () use ($material, $user) {
            $material->update([
                'verification_status' => BatchMaterial::VERIFICATION_VERIFIED,
                'verified_by' => $user->id,
                'verified_at' => now(),
            ]);
            $this->audit->record($material, 'material_verify', 'تم التحقق من المادة بنجاح');

            return $material;
        });
    }

    public function dispense(BatchMaterial $material, array $data, User $user): BatchMaterial
    {
        $this->assertOperator($user);

        $required = (float) $data['required_quantity'];
        $actual = (float) $data['actual_quantity'];

        return DB::transaction(function () use ($material, $user, $required, $actual) {
            $difference = round($actual - $required, 3);
            $differencePct = $required > 0 ? round(($difference / $required) * 100, 2) : 0;

            $material->update([
                'required_quantity' => $required,
                'actual_quantity' => $actual,
                'difference' => $difference,
                'difference_pct' => $differencePct,
                'dispensed_by' => $user->id,
                'dispensed_at' => now(),
            ]);
            $this->audit->record($material, 'material_dispense', "تم صرف المادة (الفرق {$differencePct}%)");

            return $material;
        });
    }

    private function assertOperator(User $user): void
    {
        if (! $user->hasRole('operator')) {
            throw new \RuntimeException('هذه العملية متاحة لدور المشغّل فقط — مدير النظام لا يتحقق من المواد أو يصرفها');
        }
    }

    private function reject(BatchMaterial $material, User $user, string $reason): void
    {
        DB::transaction(function () use ($material, $user, $reason) {
            $material->update([
                'verification_status' => BatchMaterial::VERIFICATION_REJECTED,
                'verified_by' => $user->id,
                'verified_at' => now(),
            ]);
            $this->audit->record($material, 'material_reject', $reason);
        });
    }
}
