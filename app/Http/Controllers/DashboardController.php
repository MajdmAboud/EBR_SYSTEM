<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Deviation;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $user = auth()->user();

        $data = [
            'batches' => Batch::count(),
            'openBatches' => Batch::whereIn('status', [Batch::STATUS_DRAFT, Batch::STATUS_IN_PROGRESS, Batch::STATUS_QC, Batch::STATUS_QA_REVIEW])->count(),
            'approvedBatches' => Batch::where('status', Batch::STATUS_APPROVED)->count(),
            'openDeviations' => Deviation::where('status', '!=', Deviation::STATUS_CLOSED)->count(),
            'recentBatches' => Batch::with('product')->latest()->limit(5)->get(),
            'myBatches' => $user->hasRole('operator') ? Batch::where('created_by', $user->id)->count() : null,
        ];

        return view('dashboard', $data);
    }
}
