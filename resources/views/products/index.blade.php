@extends('layouts.app')

@section('title', 'المنتجات')
@section('nav-products', 'active')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4">المنتجات</h1>
    @if(auth()->user()->hasPermission('products.manage'))
    <a href="{{ route('products.create') }}" class="btn btn-primary">منتج جديد</a>
    @endif
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th>الكود</th>
                    <th>الاسم</th>
                    <th>الشكل الصيدلاني</th>
                    <th>التركيز</th>
                    <th>الوحدة</th>
                    <th>الحالة</th>
                    @if(auth()->user()->hasPermission('products.manage'))<th></th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse($products as $product)
                <tr>
                    <td>{{ $product->code }}</td>
                    <td>{{ $product->name }}</td>
                    <td>{{ $product->dosage_form }}</td>
                    <td>{{ $product->strength }}</td>
                    <td>{{ $product->unit }}</td>
                    <td>
                        <span class="badge bg-{{ $product->is_active ? 'success' : 'secondary' }}">{{ $product->is_active ? 'نشط' : 'موقوف' }}</span>
                    </td>
                    @if(auth()->user()->hasPermission('products.manage'))
                    <td class="text-end">
                        <a href="{{ route('products.edit', $product) }}" class="btn btn-sm btn-outline-primary">تعديل</a>
                        <form method="POST" action="{{ route('products.destroy', $product) }}" class="d-inline" onsubmit="return confirm('حذف المنتج؟')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">حذف</button>
                        </form>
                    </td>
                    @endif
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-muted">لا توجد منتجات</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($products->hasPages())<div class="card-footer">{{ $products->links() }}</div>@endif
</div>
@endsection
