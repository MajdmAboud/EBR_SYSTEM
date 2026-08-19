<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\QcResult;
use App\Services\QcReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class QcReviewController extends Controller
{
    public function __construct(private readonly QcReviewService $service) {}

    public function review(Request $request, Batch $batch, QcResult $result): RedirectResponse
    {
        if ($result->batch_id !== $batch->id) {
            abort(404);
        }

        try {
            $this->service->review($batch, $result, $request->user());

            return back()->with('success', 'تمت مراجعة النتيجة');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('qc.review_failed', ['batch_id' => $batch->id, 'result_id' => $result->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذرت مراجعة النتيجة');
        }
    }
}
