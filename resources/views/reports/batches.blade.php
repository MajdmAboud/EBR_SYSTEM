@extends('layouts.app')

@section('title', 'تقرير سجلات التحضيرة')
@section('nav-reports', 'active')

@section('content')
<div class="page-heading">
    <h1>تقرير سجلات التحضيرة (Batch Summary)</h1>
    <a href="{{ route('reports.index') }}" class="btn btn-link btn-sm">التقارير</a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="{{ route('reports.batches') }}" class="row g-2">
            <div class="col-md-3">
                <input name="batch_number" value="{{ $filters['batch_number'] ?? '' }}" class="form-control form-control-sm" placeholder="رقم السجل">
            </div>
            <div class="col-md-3">
                <select name="product_id" class="form-select form-select-sm">
                    <option value="">كل المنتجات</option>
                    @foreach($products as $product)
                    <option value="{{ $product->id }}" @selected(($filters['product_id'] ?? '') == $product->id)>{{ $product->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">كل الحالات</option>
                    @foreach(['draft' => 'مسودة', 'in_progress' => 'قيد التنفيذ', 'qc' => 'مراجعة QC', 'qa_review' => 'مراجعة QA', 'approved' => 'معتمد', 'rejected' => 'مرفوض', 'closed' => 'مغلق', 'on_hold' => 'معلق'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <select name="created_by" class="form-select form-select-sm">
                    <option value="">كل المستخدمين</option>
                    @foreach($users as $user)
                    <option value="{{ $user->id }}" @selected(($filters['created_by'] ?? '') == $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><input name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm" title="من تاريخ"></div>
            <div class="col-md-2"><input name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm" title="إلى تاريخ"></div>
            <div class="col-md-2">
                <button class="btn btn-sm btn-primary w-100">بحث</button>
            </div>
            <div class="col-md-2">
                <a href="{{ route('reports.batches') }}" class="btn btn-sm btn-outline-secondary w-100">مسح</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>رقم السجل</th><th>المنتج</th><th>الحالة</th><th>أنشأه</th><th>تاريخ الإنشاء</th><th>مراجعة Batch</th><th></th></tr></thead>
            <tbody>
                @forelse($batches as $batch)
                <tr>
                    <td>{{ $batch->batch_number }}</td>
                    <td>{{ $batch->product?->name }}</td>
                    <td>
                        <span class="badge bg-{{ ['draft' => 'secondary', 'in_progress' => 'info', 'qc' => 'primary', 'qa_review' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'closed' => 'success', 'on_hold' => 'dark'][$batch->status] ?? 'secondary' }}">
                            {{ $batch->status }}
                        </span>
                    </td>
                    <td>{{ $batch->creator?->name }}</td>
                    <td>{{ $batch->created_at?->format('Y-m-d') }}</td>
                    <td>
                        @if($batch->review)
                            <span class="badge bg-{{ $batch->review->status === 'approved' ? 'success' : 'danger' }}">{{ $batch->review->status }}</span>
                        @else
                            <span class="badge bg-secondary">لا يوجد</span>
                        @endif
                    </td>
                    <td class="text-nowrap">
                        <a href="{{ route('batches.show', $batch) }}" class="btn btn-sm btn-outline-secondary">عرض</a>
                        <a href="{{ route('batches.record', $batch) }}" class="btn btn-sm btn-outline-primary">السجل النهائي</a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-muted">لا توجد سجلات مطابقة</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body">{{ $batches->links() }}</div>
</div>
@endsection
