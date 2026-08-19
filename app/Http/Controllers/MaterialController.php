<?php

namespace App\Http\Controllers;

use App\Models\RawMaterial;
use App\Services\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class MaterialController extends Controller
{
    public function __construct(private readonly AuditTrailService $audit) {}

    public function index(): View
    {
        return view('materials.index', ['materials' => RawMaterial::paginate(20)]);
    }

    public function create(): View
    {
        return view('materials.form', ['material' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        try {
            $material = RawMaterial::create($data);
            $this->audit->record($material, 'create', 'تم إنشاء المادة الخام');
            Log::info('material.created', ['id' => $material->id]);

            return redirect()->route('materials.index')->with('success', 'تم إنشاء المادة');
        } catch (\Throwable $e) {
            Log::error('material.create_failed', ['error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'تعذر حفظ المادة');
        }
    }

    public function edit(RawMaterial $material): View
    {
        return view('materials.form', ['material' => $material]);
    }

    public function update(Request $request, RawMaterial $material): RedirectResponse
    {
        $data = $this->validated($request);
        try {
            $old = $material->only(array_keys($data));
            $material->update($data);
            $this->audit->record($material, 'update', 'تم تعديل المادة', $old, $data);
            Log::info('material.updated', ['id' => $material->id]);

            return redirect()->route('materials.index')->with('success', 'تم تحديث المادة');
        } catch (\Throwable $e) {
            Log::error('material.update_failed', ['id' => $material->id, 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'تعذر تحديث المادة');
        }
    }

    public function destroy(RawMaterial $material): RedirectResponse
    {
        try {
            $material->delete();
            $this->audit->record($material, 'delete', 'تم حذف المادة');
            Log::info('material.deleted', ['id' => $material->id]);

            return redirect()->route('materials.index')->with('success', 'تم حذف المادة');
        } catch (\Throwable $e) {
            Log::error('material.delete_failed', ['id' => $material->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر حذف المادة (قد تكون مرتبطة بسجلات)');
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:191'],
            'supplier' => ['nullable', 'string', 'max:191'],
            'lot_number' => ['nullable', 'string', 'max:100'],
            'quantity' => ['required', 'numeric', 'min:0'],
            'unit' => ['nullable', 'string', 'max:20'],
            'expiry_date' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
