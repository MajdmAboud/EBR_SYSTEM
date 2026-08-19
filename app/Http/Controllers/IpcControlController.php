<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Services\IpcControlService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class IpcControlController extends Controller
{
    public function __construct(private readonly IpcControlService $service) {}

    public function store(Request $request, Batch $batch): RedirectResponse
    {
        $data = $request->validate([
            'workflow_step_id' => ['nullable', 'integer', 'exists:workflow_steps,id'],
            'parameter' => ['required', 'string', 'max:191'],
            'target' => ['nullable', 'numeric'],
            'min_value' => ['nullable', 'numeric'],
            'max_value' => ['nullable', 'numeric'],
            'actual_value' => ['nullable', 'numeric'],
            'remarks' => ['nullable', 'string'],
        ]);

        if ($batch->status !== Batch::STATUS_IN_PROGRESS) {
            return back()->with('error', 'لا يمكن تسجيل ضابط أثناء التشغيل (IPC) إلا أثناء تنفيذ السجل');
        }

        try {
            $this->service->record($batch, $data, $request->user());
            Log::info('ipc.stored', ['batch_id' => $batch->id]);

            return back()->with('success', 'تم تسجيل ضابط أثناء التشغيل');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('ipc.store_failed', ['batch_id' => $batch->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر تسجيل ضابط أثناء التشغيل');
        }
    }
}
