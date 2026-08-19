<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Services\FinalBatchRecordService;
use Illuminate\View\View;

/**
 * Final Electronic Batch Record — the unified, printable document for a batch.
 * Read-only: it never mutates the batch. Cross-batch access is restricted by a
 * Gate (admin/qa/qc or the batch creator).
 */
class BatchRecordController extends Controller
{
    public function __construct(private readonly FinalBatchRecordService $record) {}

    public function show(Batch $batch): View
    {
        $this->authorize('view-batch-record', $batch);

        return view('batches.record', $this->record->document($batch));
    }

    public function printRecord(Batch $batch): View
    {
        $this->authorize('view-batch-record', $batch);

        return view('batches.record_print', $this->record->document($batch));
    }
}
