<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Services\LineClearanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LineClearanceController extends Controller
{
    public function __construct(private readonly LineClearanceService $service) {}

    public function confirm(Request $request, Batch $batch): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'string'],
        ]);

        if ($batch->status !== Batch::STATUS_IN_PROGRESS) {
            return back()->with('error', 'يمكن تأكيد Line Clearance فقط أثناء التنفيذ');
        }

        try {
            $this->service->confirm($batch, $data, $request->user());
            Log::info('line_clearance.confirmed', ['batch_id' => $batch->id]);

            return back()->with('success', 'تم تأكيد جاهزية الخط');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('line_clearance.confirm_failed', ['batch_id' => $batch->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر تأكيد جاهزية الخط');
        }
    }

    public function verify(Request $request, Batch $batch): RedirectResponse
    {
        $data = $request->validate(['remarks' => ['nullable', 'string']]);

        if ($batch->status !== Batch::STATUS_IN_PROGRESS) {
            return back()->with('error', 'يمكن اعتماد Line Clearance فقط أثناء التنفيذ');
        }

        try {
            $this->service->verify($batch, $data, $request->user());
            Log::info('line_clearance.verified', ['batch_id' => $batch->id]);

            return back()->with('success', 'تم اعتماد جاهزية الخط');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('line_clearance.verify_failed', ['batch_id' => $batch->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر اعتماد جاهزية الخط');
        }
    }
}
