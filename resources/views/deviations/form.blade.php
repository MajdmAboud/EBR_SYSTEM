@extends('layouts.app')

@section('title', 'انحراف جديد')
@section('nav-deviations', 'active')

@section('content')
<div class="card">
    <div class="card-header"><h1 class="h5 mb-0">تسجيل انحراف جديد</h1></div>
    <div class="card-body">
        <form method="POST" action="{{ route('deviations.store') }}">
            @csrf
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">سجل التحضيرة</label>
                    <select name="batch_id" class="form-select">
                        <option value="">بدون سجل</option>
                        @foreach($batches as $b)
                        <option value="{{ $b->id }}" @selected(old('batch_id') == $b->id)>{{ $b->batch_number }} — {{ $b->product?->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">الخطورة *</label>
                    <select name="severity" class="form-select" required>
                        <option value="minor">ثانوي</option>
                        <option value="major">رئيسي</option>
                        <option value="critical">حرج</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">المصدر المرتبط (اختياري)</label>
                    <select name="source_type" class="form-select">
                        <option value="">بدون مصدر</option>
                        <option value="App\Models\Batch" @selected(old('source_type') === 'App\Models\Batch')>سجل التحضيرة</option>
                        <option value="App\Models\BatchStepExecution" @selected(old('source_type') === 'App\Models\BatchStepExecution')>خطوة عمل</option>
                        <option value="App\Models\IpcControl" @selected(old('source_type') === 'App\Models\IpcControl')>ضبط أثناء التشغيل (IPC)</option>
                        <option value="App\Models\QcResult" @selected(old('source_type') === 'App\Models\QcResult')>نتيجة QC</option>
                        <option value="App\Models\BatchMaterial" @selected(old('source_type') === 'App\Models\BatchMaterial')>خامة</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">رقم المصدر</label>
                    <input name="source_id" class="form-control" value="{{ old('source_id') }}" placeholder="اختياري إذا حُدد المصدر">
                </div>
                <div class="col-12"><label class="form-label">العنوان *</label><input name="title" class="form-control" value="{{ old('title') }}" required></div>
                <div class="col-12"><label class="form-label">الوصف *</label><textarea name="description" class="form-control" rows="3" required>{{ old('description') }}</textarea></div>
                <div class="col-12">
                    <button class="btn btn-primary">تسجيل</button>
                    <a href="{{ route('deviations.index') }}" class="btn btn-link">إلغاء</a>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
