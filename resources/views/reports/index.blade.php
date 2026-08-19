@extends('layouts.app')

@section('title', 'التقارير')
@section('nav-reports', 'active')

@section('content')
<h1 class="h4 mb-3">التقارير</h1>

<div class="card mb-3">
    <div class="card-header"><h2 class="h6 mb-0">التقارير التفصيلية</h2></div>
    <div class="card-body d-flex flex-wrap gap-2">
        <a href="{{ route('reports.batches') }}" class="btn btn-sm btn-outline-primary">تقرير سجلات التحضيرة</a>
        <a href="{{ route('reports.qc') }}" class="btn btn-sm btn-outline-primary">تقرير فحوصات الجودة</a>
        <a href="{{ route('reports.deviations') }}" class="btn btn-sm btn-outline-primary">تقرير الانحرافات</a>
        <a href="{{ route('audit.index') }}" class="btn btn-sm btn-outline-primary">سجل التدقيق الكامل</a>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="card text-center">
            <div class="card-body">
                <div class="fs-4 fw-bold">{{ $byStatus->sum() }}</div>
                <div class="text-muted small">إجمالي السجلات</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card text-center">
            <div class="card-body">
                <div class="fs-4 fw-bold text-success">{{ $byStatus->get('approved', 0) }}</div>
                <div class="text-muted small">معتمدة</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card text-center">
            <div class="card-body">
                <div class="fs-4 fw-bold text-warning">{{ $openDeviations }}</div>
                <div class="text-muted small">انحرافات مفتوحة</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card text-center">
            <div class="card-body">
                <div class="fs-4 fw-bold">{{ $qcResults['pass'] }} / {{ $qcResults['pass'] + $qcResults['fail'] }}</div>
                <div class="text-muted small">نتائج QC ناجحة</div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><h2 class="h6 mb-0">السجلات حسب الحالة</h2></div>
    <div class="card-body">
        <div class="row g-2">
            @foreach($byStatus as $status => $count)
            <div class="col-md-3">
                <span class="badge bg-secondary">{{ $status }}</span>
                <span class="ms-2">{{ $count }}</span>
            </div>
            @endforeach
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><h2 class="h6 mb-0">آخر التوقيعات الإلكترونية</h2></div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>النوع</th><th>الاسم</th><th>التوقيت</th></tr></thead>
            <tbody>
                @forelse($signatures as $signature)
                <tr>
                    <td>{{ $signature->signature_type }}</td>
                    <td>{{ $signature->name }}</td>
                    <td>{{ $signature->signed_at?->format('Y-m-d H:i') }}</td>
                </tr>
                @empty
                <tr><td colspan="3" class="text-center text-muted">لا توجد توقيعات</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header"><h2 class="h6 mb-0">أحدث السجلات المغلقة</h2></div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>رقم السجل</th><th>المنتج</th></tr></thead>
            <tbody>
                @forelse($recentClosed as $batch)
                <tr>
                    <td>{{ $batch->batch_number }}</td>
                    <td>{{ $batch->product?->name }}</td>
                </tr>
                @empty
                <tr><td colspan="2" class="text-center text-muted">لا توجد سجلات مغلقة</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
