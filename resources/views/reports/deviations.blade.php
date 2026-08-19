@extends('layouts.app')

@section('title', 'تقرير الانحرافات')
@section('nav-reports', 'active')

@section('content')
<div class="page-heading">
    <h1>تقرير الانحرافات (Deviation Summary)</h1>
    <a href="{{ route('reports.index') }}" class="btn btn-link btn-sm">التقارير</a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="{{ route('reports.deviations') }}" class="row g-2">
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">كل الحالات</option>
                    @foreach(['open' => 'مفتوح', 'under_investigation' => 'قيد التحقيق', 'resolved' => 'تم الحل', 'reviewed' => 'تمت المراجعة', 'closed' => 'مغلق'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="severity" class="form-select form-select-sm">
                    <option value="">كل الخطورة</option>
                    @foreach(['minor' => 'بسيط', 'major' => 'جوهري', 'critical' => 'حرج'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['severity'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <select name="batch_id" class="form-select form-select-sm">
                    <option value="">كل السجلات</option>
                    @foreach($batches as $batch)
                    <option value="{{ $batch->id }}" @selected(($filters['batch_id'] ?? '') == $batch->id)>{{ $batch->batch_number }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><input name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm" title="من تاريخ الإبلاغ"></div>
            <div class="col-md-2"><input name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm" title="إلى تاريخ الإبلاغ"></div>
            <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">بحث</button></div>
            <div class="col-md-1"><a href="{{ route('reports.deviations') }}" class="btn btn-sm btn-outline-secondary w-100">مسح</a></div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>الكود</th><th>السجل</th><th>العنوان</th><th>الخطورة</th><th>الحالة</th><th>أبلغ عنها</th><th>وقت الإبلاغ</th><th>أغلقها</th></tr></thead>
            <tbody>
                @forelse($deviations as $deviation)
                <tr>
                    <td>{{ $deviation->deviation_code }}</td>
                    <td>{{ $deviation->batch?->batch_number }}</td>
                    <td>{{ $deviation->title }}</td>
                    <td><span class="badge bg-{{ $deviation->severity === 'critical' ? 'danger' : ($deviation->severity === 'major' ? 'warning' : 'secondary') }}">{{ $deviation->severity }}</span></td>
                    <td><span class="badge bg-{{ $deviation->status === 'closed' ? 'success' : 'warning' }}">{{ $deviation->status }}</span></td>
                    <td>{{ $deviation->reporter?->name }}</td>
                    <td>{{ $deviation->reported_at?->format('Y-m-d H:i') }}</td>
                    <td>{{ $deviation->closer?->name ?? '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center text-muted">لا توجد انحرافات مطابقة</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">{{ $deviations->links() }}</div>
</div>
@endsection
