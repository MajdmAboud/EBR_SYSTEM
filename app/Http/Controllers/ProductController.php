<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\AuditTrailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private readonly AuditTrailService $audit) {}

    public function index(): View
    {
        return view('products.index', ['products' => Product::paginate(20)]);
    }

    public function create(): View
    {
        return view('products.form', ['product' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        try {
            $product = Product::create($data);
            $this->audit->record($product, 'create', 'تم إنشاء المنتج');
            Log::info('product.created', ['id' => $product->id]);

            return redirect()->route('products.index')->with('success', 'تم إنشاء المنتج بنجاح');
        } catch (\Throwable $e) {
            Log::error('product.create_failed', ['error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'تعذر حفظ المنتج');
        }
    }

    public function edit(Product $product): View
    {
        return view('products.form', ['product' => $product]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request);
        try {
            $old = $product->only(array_keys($data));
            $product->update($data);
            $this->audit->record($product, 'update', 'تم تعديل المنتج', $old, $data);
            Log::info('product.updated', ['id' => $product->id]);

            return redirect()->route('products.index')->with('success', 'تم تحديث المنتج');
        } catch (\Throwable $e) {
            Log::error('product.update_failed', ['id' => $product->id, 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'تعذر تحديث المنتج');
        }
    }

    public function destroy(Product $product): RedirectResponse
    {
        try {
            $product->delete();
            $this->audit->record($product, 'delete', 'تم حذف المنتج');
            Log::info('product.deleted', ['id' => $product->id]);

            return redirect()->route('products.index')->with('success', 'تم حذف المنتج');
        } catch (\Throwable $e) {
            Log::error('product.delete_failed', ['id' => $product->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'تعذر حذف المنتج (قد يكون مرتبطاً بسجلات)');
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:191'],
            'dosage_form' => ['nullable', 'string', 'max:100'],
            'strength' => ['nullable', 'string', 'max:50'],
            'unit' => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
