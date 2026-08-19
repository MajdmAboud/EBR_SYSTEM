@extends('layouts.app')

@section('title', 'الانحرافات')
@section('nav-deviations', 'active')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4">الانحرافات</h1>
    @if(auth()->user()->hasPermission('deviations.manage'))
    <a href="{{ route('deviations.create') }}" class="btn btn-primary">انحراف جديد</a>
    @endif
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th>الكود</th>
                    <th>السجل</th>
                    <th>العنوان</th>
                    <th>الخطورة</th>
                    <th>الحالة</th>
                    <th>الموصّل</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($deviations as $deviation)
                @php
                    $can = auth()->user()->hasPermission('deviations.manage');
                    $status = $deviation->status;
                    $badge = match($status) {
                        'closed' => 'success',
                        'reviewed' => 'primary',
                        'resolved' => 'success',
                        'under_investigation' => 'info',
                        default => 'warning',
                    };
                    $label = match($status) {
                        'closed' => 'مغلق',
                        'reviewed' => 'مراجع',
                        'resolved' => 'محلول',
                        'under_investigation' => 'قيد التحقيق',
                        default => 'مفتوح',
                    };
                @endphp
                <tr>
                    <td>{{ $deviation->deviation_code }}</td>
                    <td>{{ $deviation->batch?->batch_number }}</td>
                    <td>{{ $deviation->title }}</td>
                    <td>
                        <span class="badge bg-{{ $deviation->severity === 'critical' ? 'danger' : ($deviation->severity === 'major' ? 'warning' : 'secondary') }}">
                            {{ $deviation->severity === 'critical' ? 'حرجة' : ($deviation->severity === 'major' ? 'كبيرة' : 'بسيطة') }}
                        </span>
                    </td>
                    <td><span class="badge bg-{{ $badge }}">{{ $label }}</span></td>
                    <td>{{ $deviation->reporter?->name }}</td>
                    <td>
                        @if(in_array($status, ['open', 'under_investigation'], true) && $can)
                        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#investigate-{{ $deviation->id }}">تحقيق</button>
                        <button class="btn btn-sm btn-outline-success" data-bs-toggle="collapse" data-bs-target="#resolve-{{ $deviation->id }}">حل</button>
                        @endif
                        @if($status === 'resolved' && $can)
                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#review-{{ $deviation->id }}">مراجعة</button>
                        @endif
                        @if($status === 'reviewed' && $can)
                        <form method="POST" action="{{ route('deviations.close', $deviation) }}" class="d-inline-flex gap-1 align-items-center">
                            @csrf
                            <input name="password" type="password" class="form-control form-control-sm" style="width:130px" placeholder="كلمة المرور" autocomplete="current-password" required>
                            <button class="btn btn-sm btn-outline-primary">إغلاق</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @if(in_array($status, ['open', 'under_investigation'], true) && $can)
                <tr class="collapse" id="investigate-{{ $deviation->id }}">
                    <td colspan="7">
                        <form method="POST" action="{{ route('deviations.investigate', $deviation) }}" class="d-flex gap-2">
                            @csrf
                            <input name="investigation_notes" class="form-control form-control-sm" placeholder="نتائج التحقيق (السبب الجذري)" required>
                            <button class="btn btn-sm btn-secondary">حفظ التحقيق</button>
                        </form>
                    </td>
                </tr>
                @endif
                @if(in_array($status, ['open', 'under_investigation'], true) && $can)
                <tr class="collapse" id="resolve-{{ $deviation->id }}">
                    <td colspan="7">
                        <form method="POST" action="{{ route('deviations.resolve', $deviation) }}" class="d-flex gap-2">
                            @csrf
                            <input name="resolution_notes" class="form-control form-control-sm" placeholder="إجراءات الحل" required>
                            <button class="btn btn-sm btn-success">حفظ الحل</button>
                        </form>
                    </td>
                </tr>
                @endif
                @if($status === 'resolved' && $can)
                <tr class="collapse" id="review-{{ $deviation->id }}">
                    <td colspan="7">
                        <form method="POST" action="{{ route('deviations.review', $deviation) }}" class="d-flex gap-2">
                            @csrf
                            <input name="review_notes" class="form-control form-control-sm" placeholder="ملاحظات مراجعة الجودة" required>
                            <button class="btn btn-sm btn-primary">اعتماد المراجعة</button>
                        </form>
                    </td>
                </tr>
                @endif
                @empty
                <tr><td colspan="7" class="text-center text-muted">لا توجد انحرافات</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($deviations->hasPages())<div class="card-footer">{{ $deviations->links() }}</div>@endif
</div>
@endsection
