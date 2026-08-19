@extends('layouts.app')

@section('title', $batch ? 'تعديل سجل' : 'سجل تحضيرة جديد')
@section('nav-batches', 'active')

@section('content')
<div class="card">
    <div class="card-header"><h1 class="h5 mb-0">{{ $batch ? 'تعديل السجل' : 'سجل تحضيرة جديد' }}</h1></div>
    <div class="card-body">
        <form method="POST" action="{{ $batch ? route('batches.update', $batch) : route('batches.store') }}">
            @csrf
            @if($batch)@method('PUT')@endif
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">المنتج *</label>
                    <select name="product_id" class="form-select" required>
                        <option value="">اختر المنتج</option>
                        @foreach($products as $product)
                        <option value="{{ $product->id }}" @selected(old('product_id', $batch?->product_id) == $product->id)>{{ $product->name }} ({{ $product->code }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3"><label class="form-label">الكمية المخططة *</label><input name="planned_quantity" type="number" step="0.001" min="0.001" class="form-control" value="{{ old('planned_quantity', $batch?->planned_quantity) }}" required></div>
                <div class="col-md-3"><label class="form-label">الوحدة *</label><input name="unit" class="form-control" value="{{ old('unit', $batch?->unit) }}" required></div>
                <div class="col-md-4"><label class="form-label">تاريخ التصنيع *</label><input name="manufacture_date" type="date" class="form-control" value="{{ old('manufacture_date', $batch?->manufacture_date?->format('Y-m-d')) }}" required></div>
                <div class="col-md-4"><label class="form-label">تاريخ الانتهاء *</label><input name="expiry_date" type="date" class="form-control" value="{{ old('expiry_date', $batch?->expiry_date?->format('Y-m-d')) }}" required></div>
                <div class="col-12"><label class="form-label">ملاحظات</label><textarea name="notes" class="form-control" rows="2">{{ old('notes', $batch?->notes) }}</textarea></div>
                <div class="col-12">
                    <button class="btn btn-primary">حفظ</button>
                    <a href="{{ route('batches.index') }}" class="btn btn-link">إلغاء</a>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
