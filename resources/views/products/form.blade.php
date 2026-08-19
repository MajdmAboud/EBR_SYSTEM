@extends('layouts.app')

@section('title', $product ? 'تعديل منتج' : 'منتج جديد')
@section('nav-products', 'active')

@section('content')
<div class="card">
    <div class="card-header"><h1 class="h5 mb-0">{{ $product ? 'تعديل المنتج' : 'منتج جديد' }}</h1></div>
    <div class="card-body">
        <form method="POST" action="{{ $product ? route('products.update', $product) : route('products.store') }}">
            @csrf
            @if($product)@method('PUT')@endif
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label">الكود *</label><input name="code" class="form-control" value="{{ old('code', $product?->code) }}" required></div>
                <div class="col-md-8"><label class="form-label">الاسم *</label><input name="name" class="form-control" value="{{ old('name', $product?->name) }}" required></div>
                <div class="col-md-4"><label class="form-label">الشكل الصيدلاني</label><input name="dosage_form" class="form-control" value="{{ old('dosage_form', $product?->dosage_form) }}"></div>
                <div class="col-md-4"><label class="form-label">التركيز</label><input name="strength" class="form-control" value="{{ old('strength', $product?->strength) }}"></div>
                <div class="col-md-4"><label class="form-label">الوحدة</label><input name="unit" class="form-control" value="{{ old('unit', $product?->unit) }}"></div>
                <div class="col-12"><label class="form-label">الوصف</label><textarea name="description" class="form-control" rows="2">{{ old('description', $product?->description) }}</textarea></div>
                @if($product)
                <div class="col-12">
                    <div class="form-check">
                        <input type="checkbox" name="is_active" value="1" class="form-check-input" id="is_active" @checked(old('is_active', $product->is_active))>
                        <label for="is_active" class="form-check-label">نشط</label>
                    </div>
                </div>
                @endif
                <div class="col-12">
                    <button class="btn btn-primary">حفظ</button>
                    <a href="{{ route('products.index') }}" class="btn btn-link">إلغاء</a>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
