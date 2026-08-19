@extends('layouts.app')

@section('title', $item ? 'تعديل معدة' : 'معدة جديدة')
@section('nav-equipment', 'active')

@section('content')
<div class="card">
    <div class="card-header"><h1 class="h5 mb-0">{{ $item ? 'تعديل المعدة' : 'معدة جديدة' }}</h1></div>
    <div class="card-body">
        <form method="POST" action="{{ $item ? route('equipment.update', $item) : route('equipment.store') }}">
            @csrf
            @if($item)@method('PUT')@endif
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label">الكود *</label><input name="code" class="form-control" value="{{ old('code', $item?->code) }}" required></div>
                <div class="col-md-8"><label class="form-label">الاسم *</label><input name="name" class="form-control" value="{{ old('name', $item?->name) }}" required></div>
                <div class="col-md-4"><label class="form-label">النوع</label><input name="type" class="form-control" value="{{ old('type', $item?->type) }}"></div>
                <div class="col-md-4"><label class="form-label">الموقع</label><input name="location" class="form-control" value="{{ old('location', $item?->location) }}"></div>
                <div class="col-md-4"><label class="form-label">تاريخ المعايرة</label><input name="calibration_date" type="date" class="form-control" value="{{ old('calibration_date', $item?->calibration_date?->format('Y-m-d')) }}"></div>
                <div class="col-md-4"><label class="form-label">استحقاق المعايرة</label><input name="calibration_due_date" type="date" class="form-control" value="{{ old('calibration_due_date', $item?->calibration_due_date?->format('Y-m-d')) }}"></div>
                @if($item)
                <div class="col-12">
                    <div class="form-check">
                        <input type="checkbox" name="is_active" value="1" class="form-check-input" id="is_active" @checked(old('is_active', $item->is_active))>
                        <label for="is_active" class="form-check-label">نشط</label>
                    </div>
                </div>
                @endif
                <div class="col-12">
                    <button class="btn btn-primary">حفظ</button>
                    <a href="{{ route('equipment.index') }}" class="btn btn-link">إلغاء</a>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
