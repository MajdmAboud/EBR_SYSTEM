@extends('layouts.app')

@section('title', $material ? 'تعديل مادة' : 'مادة جديدة')
@section('nav-materials', 'active')

@section('content')
<div class="card">
    <div class="card-header"><h1 class="h5 mb-0">{{ $material ? 'تعديل المادة' : 'مادة جديدة' }}</h1></div>
    <div class="card-body">
        <form method="POST" action="{{ $material ? route('materials.update', $material) : route('materials.store') }}">
            @csrf
            @if($material)@method('PUT')@endif
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label">الكود *</label><input name="code" class="form-control" value="{{ old('code', $material?->code) }}" required></div>
                <div class="col-md-8"><label class="form-label">الاسم *</label><input name="name" class="form-control" value="{{ old('name', $material?->name) }}" required></div>
                <div class="col-md-6"><label class="form-label">المورد</label><input name="supplier" class="form-control" value="{{ old('supplier', $material?->supplier) }}"></div>
                <div class="col-md-6"><label class="form-label">رقم الدفعة</label><input name="lot_number" class="form-control" value="{{ old('lot_number', $material?->lot_number) }}"></div>
                <div class="col-md-4"><label class="form-label">الكمية *</label><input name="quantity" type="number" step="0.001" min="0" class="form-control" value="{{ old('quantity', $material?->quantity) }}" required></div>
                <div class="col-md-4"><label class="form-label">الوحدة</label><input name="unit" class="form-control" value="{{ old('unit', $material?->unit) }}"></div>
                <div class="col-md-4"><label class="form-label">انتهاء الصلاحية</label><input name="expiry_date" type="date" class="form-control" value="{{ old('expiry_date', $material?->expiry_date?->format('Y-m-d')) }}"></div>
                @if($material)
                <div class="col-12">
                    <div class="form-check">
                        <input type="checkbox" name="is_active" value="1" class="form-check-input" id="is_active" @checked(old('is_active', $material->is_active))>
                        <label for="is_active" class="form-check-label">نشط</label>
                    </div>
                </div>
                @endif
                <div class="col-12">
                    <button class="btn btn-primary">حفظ</button>
                    <a href="{{ route('materials.index') }}" class="btn btn-link">إلغاء</a>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
