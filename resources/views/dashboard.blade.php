@extends('layouts.app')

@section('title', 'لوحة التحكم')
@section('nav-dashboard', 'active')

@section('content')
<div class="page-heading">
    <h1>لوحة التحكم</h1>
    @if(auth()->user()->hasPermission('batches.create'))
    <a href="{{ route('batches.create') }}" class="btn btn-primary">سجل جديد</a>
    @endif
</div>
<div class="row g-3 mb-4">
    <div class="col-md-3 col-6">
        <div class="stat-card bg-grad-blue">
            <span class="stat-ico">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>
            </span>
            <div>
                <div class="stat-num">{{ $batches }}</div>
                <div class="stat-lbl">إجمالي السجلات</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="stat-card bg-grad-teal">
            <span class="stat-ico">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
            </span>
            <div>
                <div class="stat-num">{{ $openBatches }}</div>
                <div class="stat-lbl">قيد التنفيذ</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="stat-card bg-grad-green">
            <span class="stat-ico">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            </span>
            <div>
                <div class="stat-num">{{ $approvedBatches }}</div>
                <div class="stat-lbl">معتمدة</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-6">
        <div class="stat-card bg-grad-amber">
            <span class="stat-ico">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </span>
            <div>
                <div class="stat-num">{{ $openDeviations }}</div>
                <div class="stat-lbl">انحرافات مفتوحة</div>
            </div>
        </div>
    </div>
</div>

@if($myBatches !== null)
<div class="alert alert-info">سجلات التحضيرة التي أنشأتها: <strong>{{ $myBatches }}</strong></div>
@endif

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>أحدث سجلات التحضيرة</span>
        @if(auth()->user()->hasPermission('batches.create'))
        <a href="{{ route('batches.create') }}" class="btn btn-sm btn-primary">سجل جديد</a>
        @endif
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th>رقم السجل</th>
                    <th>المنتج</th>
                    <th>الحالة</th>
                    <th>تاريخ الإنشاء</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentBatches as $batch)
                <tr>
                    <td>{{ $batch->batch_number }}</td>
                    <td>{{ $batch->product?->name }}</td>
                    <td><span class="badge bg-{{ $batch->status === 'approved' ? 'success' : ($batch->status === 'rejected' ? 'danger' : 'secondary') }}">{{ $batch->status }}</span></td>
                    <td>{{ $batch->created_at->format('Y-m-d') }}</td>
                    <td><a href="{{ route('batches.show', $batch) }}" class="btn btn-sm btn-outline-primary">عرض</a></td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-muted">لا توجد سجلات بعد</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
