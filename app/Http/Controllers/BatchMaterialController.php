<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\BatchMaterial;
use App\Services\MaterialVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class BatchMaterialController extends Controller
{
    public function __construct(private readonly MaterialVerificationService $service) {}

    public function store(Request $request, Batch $batch): RedirectResponse
    {
        $data = $request->validate([
            'raw_material_id' => ['required', 'exists:raw_materials,id'],
            'theoretical_quantity' => ['required', 'numeric', 'gt:0'],
            'tolerance' => ['required', 'numeric', 'min:0'],
            'unit' => ['nullable', 'string', 'max:20'],
            'lot_number' => ['nullable', 'string', 'max:100'],
        ]);

        if ($batch->status !== Batch::STATUS_IN_PROGRESS) {
            return back()->with('error', 'يمكن إضافة المواد للتحقق فقط أثناء التنفيذ');
        }

        try {
            $this->service->store($batch, $data, $request->user());
            Log::info('material.added', ['batch_id' => $batch->id]);

            return back()->with('success', 'تمت إضافة المادة للتحقق');
        } catch (\Throwable $e) {
            Log::error('material.add_failed', ['batch_id' => $batch->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر إضافة المادة');
        }
    }

    public function verify(Request $request, Batch $batch, BatchMaterial $material): RedirectResponse
    {
        $data = $request->validate([
            'lot_number' => ['required', 'string', 'max:100'],
        ]);

        if ($material->batch_id !== $batch->id) {
            abort(404);
        }

        try {
            $this->service->verify($material, $data, $request->user());

            return back()->with('success', 'تم التحقق من المادة بنجاح');
        } catch (\RuntimeException $e) {
            Log::info('material.verification_rejected', ['material_id' => $material->id, 'reason' => $e->getMessage()]);

            return back()->with('error', $e->getMessage());
        }
    }

    public function dispense(Request $request, Batch $batch, BatchMaterial $material): RedirectResponse
    {
        $data = $request->validate([
            'required_quantity' => ['required', 'numeric', 'gt:0'],
            'actual_quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        if ($material->batch_id !== $batch->id) {
            abort(404);
        }

        if ($material->verification_status !== BatchMaterial::VERIFICATION_VERIFIED) {
            return back()->with('error', 'يجب التحقق من المادة أولاً قبل الصرف');
        }

        if ($batch->status !== Batch::STATUS_IN_PROGRESS) {
            return back()->with('error', 'يمكن صرف المواد فقط أثناء التنفيذ');
        }

        try {
            $fresh = $this->service->dispense($material, $data, $request->user());
            Log::info('material.dispensed', ['material_id' => $material->id, 'batch_id' => $batch->id]);

            if ($fresh->difference_pct !== null && $fresh->tolerance !== null
                && abs((float) $fresh->difference_pct) > (float) $fresh->tolerance) {
                return back()->with('warning', 'تم تسجيل الصرف، لكن الكمية خارج حدود التسامح — الانتقال إلى QC مقيد');
            }

            return back()->with('success', 'تم تسجيل الصرف والوزن');
        } catch (\Throwable $e) {
            Log::error('material.dispense_failed', ['material_id' => $material->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر تسجيل الصرف');
        }
    }
}
