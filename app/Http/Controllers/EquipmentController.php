<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Services\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class EquipmentController extends Controller
{
    public function __construct(private readonly AuditTrailService $audit) {}

    public function index(): View
    {
        return view('equipment.index', ['equipment' => Equipment::paginate(20)]);
    }

    public function create(): View
    {
        return view('equipment.form', ['item' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        try {
            $item = Equipment::create($data);
            $this->audit->record($item, 'create', 'تم إنشاء المعدة');
            Log::info('equipment.created', ['id' => $item->id]);

            return redirect()->route('equipment.index')->with('success', 'تم إنشاء المعدة');
        } catch (\Throwable $e) {
            Log::error('equipment.create_failed', ['error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'تعذر حفظ المعدة');
        }
    }

    public function edit(Equipment $equipment): View
    {
        return view('equipment.form', ['item' => $equipment]);
    }

    public function update(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $this->validated($request);
        try {
            $old = $equipment->only(array_keys($data));
            $equipment->update($data);
            $this->audit->record($equipment, 'update', 'تم تعديل المعدة', $old, $data);
            Log::info('equipment.updated', ['id' => $equipment->id]);

            return redirect()->route('equipment.index')->with('success', 'تم تحديث المعدة');
        } catch (\Throwable $e) {
            Log::error('equipment.update_failed', ['id' => $equipment->id, 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'تعذر تحديث المعدة');
        }
    }

    public function destroy(Equipment $equipment): RedirectResponse
    {
        try {
            $equipment->delete();
            $this->audit->record($equipment, 'delete', 'تم حذف المعدة');
            Log::info('equipment.deleted', ['id' => $equipment->id]);

            return redirect()->route('equipment.index')->with('success', 'تم حذف المعدة');
        } catch (\Throwable $e) {
            Log::error('equipment.delete_failed', ['id' => $equipment->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر حذف المعدة (قد تكون مرتبطة بسجلات)');
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:191'],
            'type' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:191'],
            'calibration_date' => ['nullable', 'date'],
            'calibration_due_date' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
