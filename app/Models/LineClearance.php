<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'batch_id', 'status', 'checklist', 'confirmed_by', 'confirmed_at',
    'verified_by', 'verified_at', 'remarks',
])]
class LineClearance extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_APPROVED = 'approved';

    protected function casts(): array
    {
        return [
            'checklist' => 'array',
            'confirmed_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Academic, concise line clearance checklist (not a full GMP checklist).
     * Each item holds a real, verifiable value (checked = true/false).
     */
    public static function defaultChecklist(): array
    {
        return [
            ['key' => 'no_residue', 'label' => 'خلو منطقة العمل من بقايا التشغيلة السابقة', 'checked' => false],
            ['key' => 'cleanliness', 'label' => 'نظافة منطقة ومعدات التصنيع', 'checked' => false],
            ['key' => 'correct_materials_equipment', 'label' => 'توفر المواد والمعدات الصحيحة للتشغيلة', 'checked' => false],
            ['key' => 'area_ready', 'label' => 'جاهزية منطقة التصنيع', 'checked' => false],
            ['key' => 'no_foreign_batch_material', 'label' => 'عدم وجود Batch أو مادة غير متعلقين بالتشغيلة الحالية', 'checked' => false],
        ];
    }

    public function isCompleteChecklist(): bool
    {
        $checklist = $this->checklist ?? [];

        if (! is_array($checklist) || count($checklist) === 0) {
            return false;
        }

        $checkedKeys = collect($checklist)->where('checked', true)->pluck('key')->all();

        return count(array_diff(array_column(self::defaultChecklist(), 'key'), $checkedKeys)) === 0;
    }
}
