@extends('layouts.app')

@section('title', 'سجلات التحضيرة')
@section('nav-batches', 'active')

@php
    $badge = [
        'draft' => 'secondary', 'in_progress' => 'info', 'qc' => 'primary',
        'qa_review' => 'warning', 'approved' => 'success', 'rejected' => 'danger',
        'on_hold' => 'dark', 'closed' => 'success',
    ];
    $labels = [
        'draft' => 'مسودة', 'in_progress' => 'قيد التنفيذ', 'qc' => 'مراجعة QC',
        'qa_review' => 'مراجعة QA', 'approved' => 'معتمد', 'rejected' => 'مرفوض',
        'on_hold' => 'معلق', 'closed' => 'مغلق',
    ];
@endphp

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4">سجلات التحضيرة</h1>
    @if(auth()->user()->hasPermission('batches.create'))
    <a href="{{ route('batches.create') }}" class="btn btn-primary">سجل جديد</a>
    @endif
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th>رقم السجل</th>
                    <th>المنتج</th>
                    <th>الكمية</th>
                    <th>الحالة</th>
                    <th>المنشئ</th>
                    <th>التاريخ</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($batches as $batch)
                <tr>
                    <td>{{ $batch->batch_number }}</td>
                    <td>{{ $batch->product?->name }}</td>
                    <td>{{ $batch->planned_quantity }} {{ $batch->unit }}</td>
                    <td><span class="badge bg-{{ $badge[$batch->status] ?? 'secondary' }}">{{ $labels[$batch->status] ?? $batch->status }}</span></td>
                    <td>{{ $batch->creator?->name }}</td>
                    <td>{{ $batch->created_at->format('Y-m-d') }}</td>
                    <td><a href="{{ route('batches.show', $batch) }}" class="btn btn-sm btn-outline-primary">عرض</a></td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-muted">لا توجد سجلات</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($batches->hasPages())<div class="card-footer">{{ $batches->links() }}</div>@endif
</div>
@endsection
