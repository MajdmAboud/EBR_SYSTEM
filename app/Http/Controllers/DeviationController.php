<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Deviation;
use App\Services\DeviationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class DeviationController extends Controller
{
    public function __construct(private readonly DeviationService $service) {}

    public function index(): View
    {
        return view('deviations.index', [
            'deviations' => Deviation::with('batch', 'reporter')->latest()->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('deviations.form', [
            'deviation' => null,
            'batches' => Batch::orderBy('batch_number')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'batch_id' => ['nullable', 'exists:batches,id'],
            'source_type' => ['nullable', 'string'],
            'source_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:191'],
            'description' => ['required', 'string'],
            'severity' => ['required', 'in:minor,major,critical'],
        ]);

        try {
            $batch = isset($data['batch_id']) ? Batch::find($data['batch_id']) : null;
            $this->service->create($batch, $data, $request->user());

            return redirect()->route('deviations.index')->with('success', 'تم تسجيل الانحراف');
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('deviation.create_failed', ['error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'تعذر تسجيل الانحراف');
        }
    }

    public function investigate(Request $request, Deviation $deviation): RedirectResponse
    {
        $data = $request->validate([
            'investigation_notes' => ['required', 'string'],
        ]);

        try {
            $this->service->investigate($deviation, $data['investigation_notes'], $request->user());

            return back()->with('success', 'تم توثيق التحقيق');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('deviation.investigate_failed', ['id' => $deviation->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر توثيق التحقيق');
        }
    }

    public function resolve(Request $request, Deviation $deviation): RedirectResponse
    {
        $data = $request->validate([
            'resolution_notes' => ['required', 'string'],
        ]);

        try {
            $this->service->resolve($deviation, $data['resolution_notes'], $request->user());

            return back()->with('success', 'تم حل الانحراف');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('deviation.resolve_failed', ['id' => $deviation->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر حل الانحراف');
        }
    }

    public function review(Request $request, Deviation $deviation): RedirectResponse
    {
        $this->authorize('review', $deviation);

        $data = $request->validate([
            'review_notes' => ['required', 'string'],
        ]);

        try {
            $this->service->review($deviation, $data['review_notes'], $request->user());

            return back()->with('success', 'تمت مراجعة الانحراف');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('deviation.review_failed', ['id' => $deviation->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذرت مراجعة الانحراف');
        }
    }

    public function close(Request $request, Deviation $deviation): RedirectResponse
    {
        $this->authorize('close', $deviation);

        $data = $request->validate([
            'password' => ['nullable', 'string'],
            'purpose' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->service->close(
                $deviation,
                $request->user(),
                $data['password'] ?? null,
                $data['purpose'] ?? null,
                $request->ip(),
            );

            return back()->with('success', 'تم إغلاق الانحراف');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('deviation.close_failed', ['id' => $deviation->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر إغلاق الانحراف');
        }
    }
}
