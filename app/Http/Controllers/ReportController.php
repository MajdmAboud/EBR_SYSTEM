<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Deviation;
use App\Models\ElectronicSignature;
use App\Models\Product;
use App\Models\QcResult;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(): View
    {
        return view('reports.index', [
            'byStatus' => Batch::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status'),
            'openDeviations' => Deviation::where('status', '!=', Deviation::STATUS_CLOSED)->count(),
            'qcResults' => [
                'pass' => QcResult::where('status', QcResult::STATUS_PASS)->count(),
                'fail' => QcResult::where('status', QcResult::STATUS_FAIL)->count(),
            ],
            'signatures' => ElectronicSignature::with('user')->latest()->limit(10)->get(),
            'recentClosed' => Batch::where('status', Batch::STATUS_CLOSED)->latest()->limit(5)->get(),
        ]);
    }

    /**
     * Batch Summary report with filters (batch number, product, status,
     * date range, creator). Relations are eager loaded to avoid N+1.
     */
    public function batches(Request $request): View
    {
        $query = Batch::with('product', 'creator', 'review')
            ->when($request->filled('batch_number'), fn ($q) => $q->where('batch_number', 'like', '%'.$request->string('batch_number').'%'))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('created_by'), fn ($q) => $q->where('created_by', $request->integer('created_by')))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('created_at', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('created_at', '<=', $request->date('date_to')))
            ->latest();

        return view('reports.batches', [
            'batches' => $query->paginate(20)->withQueryString(),
            'products' => Product::orderBy('name')->get(),
            'users' => User::with('role')->orderBy('name')->get(),
            'filters' => $request->only(['batch_number', 'product_id', 'status', 'created_by', 'date_from', 'date_to']),
        ]);
    }

    /**
     * QC Summary report (per result, eager loaded batch/product/tester).
     */
    public function qc(Request $request): View
    {
        $query = QcResult::with('batch.product', 'tester', 'reviewer')
            ->when($request->filled('batch_id'), fn ($q) => $q->where('batch_id', $request->integer('batch_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('tested_at', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('tested_at', '<=', $request->date('date_to')))
            ->latest('tested_at');

        return view('reports.qc', [
            'results' => $query->paginate(20)->withQueryString(),
            'batches' => Batch::orderBy('batch_number')->get(),
            'filters' => $request->only(['batch_id', 'status', 'date_from', 'date_to']),
        ]);
    }

    /**
     * Deviation Summary report (eager loaded batch/reporter/closer).
     */
    public function deviations(Request $request): View
    {
        $query = Deviation::with('batch', 'reporter', 'closer')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('severity'), fn ($q) => $q->where('severity', $request->string('severity')))
            ->when($request->filled('batch_id'), fn ($q) => $q->where('batch_id', $request->integer('batch_id')))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('reported_at', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('reported_at', '<=', $request->date('date_to')))
            ->latest('reported_at');

        return view('reports.deviations', [
            'deviations' => $query->paginate(20)->withQueryString(),
            'batches' => Batch::orderBy('batch_number')->get(),
            'filters' => $request->only(['status', 'severity', 'batch_id', 'date_from', 'date_to']),
        ]);
    }
}
