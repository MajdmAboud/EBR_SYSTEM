@extends('layouts.app')

@section('title', 'تقرير فحوصات الجودة')
@section('nav-reports', 'active')

@section('content')
<div class="page-heading">
    <h1>تقرير فحوصات الجودة (QC Summary)</h1>
    <a href="{{ route('reports.index') }}" class="btn btn-link btn-sm">التقارير</a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="{{ route('reports.qc') }}" class="row g-2">
            <div class="col-md-4">
                <select name="batch_id" class="form-select form-select-sm">
                    <option value="">كل السجلات</option>
                    @foreach($batches as $batch)
                    <option value="{{ $batch->id }}" @selected(($filters['batch_id'] ?? '') == $batch->id)>{{ $batch->batch_number }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">كل النتائج</option>
                    <option value="pass" @selected(($filters['status'] ?? '') === 'pass')>ناجح (PASS)</option>
                    <option value="fail" @selected(($filters['status'] ?? '') === 'fail')>فاشل (FAIL)</option>
                </select>
            </div>
            <div class="col-md-2"><input name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm" title="من تاريخ الفحص"></div>
            <div class="col-md-2"><input name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm" title="إلى تاريخ الفحص"></div>
            <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">بحث</button></div>
            <div class="col-md-1"><a href="{{ route('reports.qc') }}" class="btn btn-sm btn-outline-secondary w-100">مسح</a></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>السجل</th><th>المنتج</th><th>الاختبار</th><th>المعيار</th><th>النتيجة</th><th>الحالة</th><th>الفاحص</th><th>وقت الفحص</th><th>المراجعة</th></tr></thead>
            <tbody>
                @forelse($results as $result)
                <tr>
                    <td>{{ $result->batch?->batch_number }}</td>
                    <td>{{ $result->batch?->product?->name }}</td>
                    <td>{{ $result->test_name }}</td>
                    <td>{{ $result->specification }}</td>
                    <td>{{ $result->result_value }} {{ $result->unit }}</td>
                    <td><span class="badge bg-{{ $result->status === 'pass' ? 'success' : 'danger' }}">{{ $result->status === 'pass' ? 'PASS' : 'FAIL' }}</span></td>
                    <td>{{ $result->tester?->name }}</td>
                    <td>{{ $result->tested_at?->format('Y-m-d H:i') }}</td>
                    <td>
                        @if($result->reviewed_by !== null)
                            <span class="badge bg-success">مراجَع</span>
                        @else
                            <span class="badge bg-secondary">غير مراجَع</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="9" class="text-center text-muted">لا توجد نتائج مطابقة</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">{{ $results->links() }}</div>
</div>
@endsection
