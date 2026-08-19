<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\BatchEquipment;
use App\Services\EquipmentVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class BatchEquipmentController extends Controller
{
    public function __construct(private readonly EquipmentVerificationService $service) {}

    public function store(Request $request, Batch $batch): RedirectResponse
    {
        $data = $request->validate([
            'equipment_id' => ['required', 'exists:equipment,id'],
            'usage_date' => ['nullable', 'date'],
        ]);

        if ($batch->status !== Batch::STATUS_IN_PROGRESS) {
            return back()->with('error', 'يمكن إضافة المعدات للتحقق فقط أثناء التنفيذ');
        }

        try {
            $this->service->store($batch, $data, $request->user());
            Log::info('equipment.added', ['batch_id' => $batch->id, 'equipment_id' => $data['equipment_id']]);

            return back()->with('success', 'تمت إضافة المعدة للتحقق');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('equipment.add_failed', ['batch_id' => $batch->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر إضافة المعدة');
        }
    }

    public function verify(Request $request, Batch $batch, BatchEquipment $batchEquipment): RedirectResponse
    {
        if ($batchEquipment->batch_id !== $batch->id) {
            abort(404);
        }

        if ($batch->status !== Batch::STATUS_IN_PROGRESS) {
            return back()->with('error', 'يمكن التحقق من المعدات فقط أثناء التنفيذ');
        }

        try {
            $this->service->verify($batchEquipment, $request->user());
            Log::info('equipment.verified', ['batch_id' => $batch->id, 'batch_equipment_id' => $batchEquipment->id]);

            return back()->with('success', 'تم التحقق من المعدة واعتمادها للاستخدام');
        } catch (\RuntimeException $e) {
            Log::info('equipment.verification_rejected', ['batch_equipment_id' => $batchEquipment->id, 'reason' => $e->getMessage()]);

            return back()->with('error', $e->getMessage());
        }
    }
}
