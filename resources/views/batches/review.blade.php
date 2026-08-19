@extends('layouts.app')

@section('title', 'مراجعة Batch — '.$batch->batch_number)
@section('nav-batches', 'active')

@php
    $flags = $summary['flags'];
    $allOk = $summary['all_ok'];
    $details = $summary['details'];
    $sections = [
        ['key' => 'materials', 'label' => 'المواد والصرف'],
        ['key' => 'equipment', 'label' => 'المعدات'],
        ['key' => 'steps', 'label' => 'تنفيذ الخطوات'],
        ['key' => 'ipc', 'label' => 'ضوابط أثناء التشغيل (IPC)'],
        ['key' => 'qc', 'label' => 'نتائج مراقبة الجودة'],
        ['key' => 'deviations', 'label' => 'الانحرافات'],
        ['key' => 'audit', 'label' => 'سجل التدقيق'],
        ['key' => 'reconciliation', 'label' => 'الموازنة'],
    ];
@endphp

@section('content')
<div class="page-heading">
    <h1>مراجعة Batch: {{ $batch->batch_number }}</h1>
    <a href="{{ route('batches.show', $batch) }}" class="btn btn-link">رجوع إلى السجل</a>
</div>

<div class="card mb-3 {{ $allOk ? 'border-success' : 'border-danger' }}">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <span class="badge bg-{{ $allOk ? 'success' : 'danger' }} fs-6 px-3 py-2">
                {{ $allOk ? 'جاهز للاعتماد' : 'غير جاهز للاعتماد' }}
            </span>
            <div class="small text-muted">
                <div>حُسبت النتيجة خادمياً من البيانات الفعلية — {{ \Carbon\Carbon::parse($summary['checked_at'])->format('Y-m-d H:i') }}</div>
                <div>حالة السجل: {{ $batch->status }} · المنتج: {{ $batch->product?->name }}</div>
            </div>
        </div>
        <div class="ms-auto d-flex gap-2 flex-wrap">
            @foreach($sections as $section)
            @php($ok = $details[$section['key']]['ok'])
            <span class="badge bg-{{ $ok ? 'success' : ($flags[$section['key'].'_ok'] === true ? 'success' : 'danger') }} py-1" title="{{ $section['label'] }}">
                {{ $section['label'] }}: {{ $ok ? 'ناجح' : 'فاشل' }}
            </span>
            @endforeach
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    @foreach($sections as $section)
    @php($detail = $details[$section['key']])
    <div class="col-lg-6">
        <div class="card h-100 {{ $detail['ok'] ? 'border-success' : 'border-danger' }}">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0">{{ $section['label'] }}</h2>
                <span class="badge bg-{{ $detail['ok'] ? 'success' : 'danger' }}">
                    {{ $detail['ok'] ? 'PASS' : 'FAIL' }}
                </span>
            </div>
            <div class="card-body">
                @if(count($detail['reasons']) > 0)
                <ul class="text-danger small mb-2">
                    @foreach($detail['reasons'] as $reason)
                    <li>{{ $reason }}</li>
                    @endforeach
                </ul>
                @else
                <div class="text-success small mb-2">كل العناصر مكتملة ومطابقة للمتطلبات.</div>
                @endif

                @if(count($detail['items']) > 0)
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <tbody>
                            @foreach($detail['items'] as $item)
                            <tr>
                                <td class="ps-2">
                                    <span class="me-1">{{ $item['ok'] ? '✓' : '✗' }}</span>{{ $item['label'] }}
                                    @if($item['reason'])
                                    <div class="small text-muted">{{ $item['reason'] }}</div>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    <span class="badge bg-{{ $item['ok'] ? 'success' : 'danger' }}">{{ $item['ok'] ? 'ناجح' : 'فاشل' }}</span>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </div>
    </div>
    @endforeach
</div>

@if($batch->status === 'qa_review')
<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h2 class="h6 mb-0">الموازنة (Reconciliation)</h2></div>
            <div class="card-body">
                @forelse($batch->reconciliation ? collect([$batch->reconciliation]) : collect() as $reconciliation)
                <div class="small text-muted mb-2">
                    <span class="badge bg-{{ $reconciliation->result === 'acceptable' ? 'success' : 'danger' }}">
                        {{ $reconciliation->result === 'acceptable' ? 'مقبولة' : 'خارج الحدود' }}
                    </span>
                    الفرق {{ $reconciliation->difference }} ({{ $reconciliation->difference_pct }}%) ضمن تسامح {{ $reconciliation->allowed_tolerance }}%
                </div>
                @empty
                <div class="small text-muted mb-2">لا توجد موازنة مسجلة بعد.</div>
                @endforelse

                <form method="POST" action="{{ route('batches.review.reconciliation', $batch) }}" class="row g-2">
                    @csrf
                    <div class="col-md-4"><label class="form-label small">الكمية المدخلة</label><input name="input_quantity" type="number" step="0.001" min="0" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label small">الكمية المخرجة</label><input name="output_quantity" type="number" step="0.001" min="0" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label small">الهالك</label><input name="waste_quantity" type="number" step="0.001" min="0" value="0" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small">الكمية المتوقعة</label><input name="expected_output" type="number" step="0.001" min="0.001" class="form-control form-control-sm" required></div>
                    <div class="col-md-4"><label class="form-label small">الكمية الفعلية (اختياري)</label><input name="actual_output" type="number" step="0.001" min="0" class="form-control form-control-sm" placeholder="إلا تُدخل = مخرج − هالك"></div>
                    <div class="col-md-4"><label class="form-label small">التسامح %</label><input name="allowed_tolerance" type="number" step="0.01" min="0" value="2" class="form-control form-control-sm" required></div>
                    <div class="col-12"><button class="btn btn-sm btn-primary">تسجيل الموازنة</button></div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h2 class="h6 mb-0">إجراءات QA</h2></div>
            <div class="card-body">
                @if($allOk)
                <form method="POST" action="{{ route('batches.review.approve', $batch) }}" class="row g-2">
                    @csrf
                    <div class="col-md-8"><label class="form-label small">الغرض من الاعتماد</label><input name="purpose" class="form-control form-control-sm" placeholder="مثال: مراجعة واعتماد السجل" required></div>
                    <div class="col-md-4"><label class="form-label small">كلمة المرور (توقيع إلكتروني)</label><input name="password" type="password" class="form-control form-control-sm" required></div>
                    <div class="col-12"><button class="btn btn-sm btn-success">اعتماد السجل</button></div>
                </form>
                <hr>
                @else
                <div class="alert alert-warning small mb-3">
                    لا يمكن الاعتماد قبل استيفاء كل الفحوصات — لا يمكن تغيير النتائج المحسوبة يدوياً.
                </div>
                @endif
                <form method="POST" action="{{ route('batches.review.reject', $batch) }}" class="row g-2">
                    @csrf
                    <div class="col-12"><label class="form-label small">سبب الرفض (إلزامي)</label><textarea name="notes" class="form-control form-control-sm" rows="2" required></textarea></div>
                    <div class="col-12"><label class="form-label small">كلمة المرور (توقيع إلكتروني)</label><input name="password" type="password" class="form-control form-control-sm" autocomplete="current-password" required></div>
                    <div class="col-12"><button class="btn btn-sm btn-outline-danger">رفض السجل</button></div>
                </form>
            </div>
        </div>
    </div>
</div>
@else
<div class="card">
    <div class="card-body text-muted small">
        إجراءات المراجعة متاحة فقط أثناء حالة «مراجعة QA». الحالة الحالية: {{ $batch->status }}
    </div>
</div>
@endif
@endsection
