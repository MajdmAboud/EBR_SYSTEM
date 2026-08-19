@extends('layouts.app')

@section('title', 'سجل '.$batch->batch_number)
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
    $transitions = [
        'draft' => ['in_progress' => 'بدء التنفيذ', 'on_hold' => 'تعليق'],
        'in_progress' => ['qc' => 'إرسال إلى QC', 'on_hold' => 'تعليق'],
        'qc' => ['qa_review' => 'إرسال إلى QA', 'rejected' => 'رفض', 'on_hold' => 'تعليق'],
        'qa_review' => ['approved' => 'اعتماد', 'rejected' => 'رفض', 'on_hold' => 'تعليق'],
        'approved' => ['closed' => 'إغلاق', 'on_hold' => 'تعليق'],
        'on_hold' => ['in_progress' => 'استئناف التنفيذ'],
    ];
    $canManage = auth()->user()->hasPermission('batches.execute');
    $canQc = auth()->user()->hasPermission('batches.qc');
    $canApprove = auth()->user()->hasPermission('batches.approve');
    $canVerifyMaterials = auth()->user()->hasPermission('materials.verify');
    $canVerifyEquipment = auth()->user()->hasPermission('equipment.verify');
    $canManageIpc = auth()->user()->hasPermission('ipc.manage');
    $canReview = auth()->user()->hasPermission('batches.review');
@endphp

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4">سجل التحضيرة: {{ $batch->batch_number }}</h1>
    <div class="d-flex gap-2">
        <a href="{{ route('batches.record', $batch) }}" class="btn btn-sm btn-outline-primary">السجل الإلكتروني النهائي</a>
        @if($batch->status === 'qa_review' && $canReview)
        <a href="{{ route('batches.review.show', $batch) }}" class="btn btn-sm btn-primary">مراجعة Batch</a>
        @endif
        <a href="{{ route('batches.index') }}" class="btn btn-link">رجوع</a>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <div class="row">
            <div class="col-md-3"><strong>المنتج:</strong> {{ $batch->product?->name }}</div>
            <div class="col-md-3"><strong>الكمية:</strong> {{ $batch->planned_quantity }} {{ $batch->unit }}</div>
            <div class="col-md-2"><strong>التصنيع:</strong> {{ $batch->manufacture_date?->format('Y-m-d') }}</div>
            <div class="col-md-2"><strong>الانتهاء:</strong> {{ $batch->expiry_date?->format('Y-m-d') }}</div>
            <div class="col-md-2"><strong>الحالة:</strong> <span class="badge bg-{{ $badge[$batch->status] ?? 'secondary' }}">{{ $labels[$batch->status] ?? $batch->status }}</span></div>
        </div>
        @if($batch->notes)<div class="mt-2 text-muted small">{{ $batch->notes }}</div>@endif

        @if(isset($transitions[$batch->status]) && $canManage)
        <form method="POST" action="{{ route('batches.transition', $batch) }}" class="mt-3 d-flex gap-2 align-items-center flex-wrap">
            @csrf
            <input type="hidden" name="to" id="transition_to">
            <select id="transition_select" class="form-select form-select-sm w-auto">
                <option value="">اختر الانتقال...</option>
                @foreach($transitions[$batch->status] as $to => $label)
                <option value="{{ $to }}">{{ $label }}</option>
                @endforeach
            </select>
            <input name="reason" class="form-control form-control-sm" style="max-width:250px" placeholder="السبب (للتأكيد/الرفض)">
            <input name="password" type="password" id="transition_password" class="form-control form-control-sm d-none" style="max-width:200px" placeholder="كلمة المرور (إغلاق السجل)" autocomplete="current-password">
            <button class="btn btn-sm btn-primary" id="transition_btn" disabled>تنفيذ الانتقال</button>
        </form>
        @endif
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h2 class="h6 mb-0">خطوات العمل</h2></div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>#</th><th>الخطوة</th><th>الحالة</th><th>نفّذها</th><th></th></tr></thead>
                    <tbody>
                        @foreach($batch->workflowSteps as $step)
                        @php
                            $lastExecution = $step->executions->last();
                        @endphp
                        <tr>
                            <td>{{ $step->step_number }}</td>
                            <td>
                                {{ $step->name }}
                                @if($step->acceptance_min !== null || $step->acceptance_max !== null)
                                <span class="small text-muted d-block">الحدود: {{ $step->acceptance_min }} – {{ $step->acceptance_max }}</span>
                                @endif
                            </td>
                            <td>
                                @if($lastExecution)
                                    <span class="badge bg-{{ $lastExecution->validation_status === 'oos' ? 'danger' : 'success' }}">
                                        {{ $lastExecution->validation_status === 'oos' ? 'خارج الحدود' : 'ضمن الحدود' }}
                                    </span>
                                @else
                                    <span class="badge bg-{{ $step->status === 'completed' ? 'success' : 'secondary' }}">
                                        {{ $step->status === 'completed' ? 'مكتملة' : 'قيد الانتظار' }}
                                    </span>
                                @endif
                                @if($lastExecution)
                                    <div class="small text-muted">
                                        القيمة: {{ $lastExecution->actual_value }} ·
                                        {{ $lastExecution->executor?->name }} ·
                                        {{ $lastExecution->completed_at?->format('Y-m-d H:i') }}
                                    </div>
                                @elseif($step->remarks)
                                    <div class="small text-muted">{{ $step->remarks }}</div>
                                @endif
                            </td>
                            <td>{{ $step->performer?->name }}</td>
                            <td>
                                @if($step->status !== 'completed' && $batch->status === 'in_progress' && $canManage)
                                <form method="POST" action="{{ route('batches.steps.execute', [$batch, $step]) }}" class="d-flex flex-column gap-1" style="min-width:230px">
                                    @csrf
                                    <div class="d-flex gap-1">
                                        <input name="actual_value" type="number" step="0.001" class="form-control form-control-sm" style="width:110px" placeholder="القيمة الفعلية">
                                        <input name="temperature" type="number" step="0.01" class="form-control form-control-sm" style="width:90px" placeholder="درجة حرارة">
                                    </div>
                                    <div class="d-flex gap-1">
                                        <input name="input_quantity" type="number" step="0.001" min="0" class="form-control form-control-sm" style="width:90px" placeholder="الكمية المدخلة">
                                        <input name="output_quantity" type="number" step="0.001" min="0" class="form-control form-control-sm" style="width:90px" placeholder="الكمية المخرجة">
                                        <input name="duration_minutes" type="number" min="0" class="form-control form-control-sm" style="width:80px" placeholder="الدقائق">
                                    </div>
                                    <select name="equipment_id" class="form-select form-select-sm">
                                        <option value="">المعدة (اختياري)</option>
                                        @foreach($batch->equipment->where('verification_status', 'verified') as $batchEquipment)
                                        <option value="{{ $batchEquipment->equipment_id }}">{{ $batchEquipment->equipment?->name }}</option>
                                        @endforeach
                                    </select>
                                    <input name="remarks" class="form-control form-control-sm" placeholder="ملاحظات">
                                    <button class="btn btn-sm btn-outline-success">تنفيذ الخطوة</button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100 mb-3">
            <div class="card-header"><h2 class="h6 mb-0">نتائج مراقبة الجودة</h2></div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>الاختبار</th><th>المعيار</th><th>النتيجة</th><th>الحالة</th><th>الفاحص</th><th>المراجعة</th><th></th></tr></thead>
                    <tbody>
                        @forelse($batch->qcResults as $result)
                        <tr>
                            <td>{{ $result->test_name }}</td>
                            <td>{{ $result->specification }}</td>
                            <td>{{ $result->result_value }} {{ $result->unit }}</td>
                            <td><span class="badge bg-{{ $result->status === 'pass' ? 'success' : 'danger' }}">{{ $result->status === 'pass' ? 'ناجح' : 'فاشل' }}</span></td>
                            <td>{{ $result->tester?->name }}</td>
                            <td>
                                @if($result->reviewed_by !== null && $result->reviewed_at !== null)
                                    <span class="badge bg-success">مراجَع</span>
                                    <div class="small text-muted">{{ $result->reviewer?->name }} · {{ $result->reviewed_at?->format('Y-m-d H:i') }}</div>
                                @else
                                    <span class="badge bg-secondary">غير مراجَع</span>
                                @endif
                            </td>
                            <td>
                                @if($result->reviewed_by === null && $canQc && $batch->status === 'qc')
                                <form method="POST" action="{{ route('batches.qc.review', [$batch, $result]) }}">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-primary">مراجعة</button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="7" class="text-center text-muted">لا توجد نتائج بعد</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($canQc && in_array($batch->status, ['in_progress', 'qc'], true))
            <div class="card-body border-top">
                <form method="POST" action="{{ route('batches.qc.store', $batch) }}" class="row g-2">
                    @csrf
                    <div class="col-md-4"><input name="test_name" class="form-control form-control-sm" placeholder="اسم الاختبار" required></div>
                    <div class="col-md-4"><input name="specification" class="form-control form-control-sm" placeholder="المعيار" required></div>
                    <div class="col-md-4"><input name="method" class="form-control form-control-sm" placeholder="الطريقة"></div>
                    <div class="col-md-4"><input name="result_value" class="form-control form-control-sm" placeholder="القيمة" required></div>
                    <div class="col-md-2"><input name="unit" class="form-control form-control-sm" placeholder="الوحدة"></div>
                    <div class="col-md-3">
                        <select name="status" class="form-select form-select-sm" required>
                            <option value="pass">ناجح</option>
                            <option value="fail">فاشل</option>
                        </select>
                    </div>
                    <div class="col-md-9"><input name="remarks" class="form-control form-control-sm" placeholder="ملاحظات"></div>
                    <div class="col-12"><button class="btn btn-sm btn-primary">إضافة نتيجة</button></div>
                </form>
            </div>
            @endif
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><h2 class="h6 mb-0">المواد: التحقق والصرف</h2></div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>المادة</th><th>اللوت</th><th>المطلوب</th><th>التسامح</th><th>التحقق</th><th>الصرف</th><th>الفرق %</th><th></th></tr></thead>
            <tbody>
                @forelse($batch->materials as $material)
                <tr>
                    <td>{{ $material->rawMaterial?->name }} <span class="text-muted small">({{ $material->rawMaterial?->code }})</span></td>
                    <td>{{ $material->lot_number }}</td>
                    <td>{{ $material->theoretical_quantity }} {{ $material->unit }}</td>
                    <td>±{{ $material->tolerance }}%</td>
                    <td>
                        <span class="badge bg-{{ $material->verification_status === 'verified' ? 'success' : ($material->verification_status === 'rejected' ? 'danger' : 'secondary') }}">
                            {{ $material->verification_status === 'verified' ? 'محقّق' : ($material->verification_status === 'rejected' ? 'مرفوض' : 'قيد الانتظار') }}
                        </span>
                        @if($material->verifier)<div class="small text-muted">{{ $material->verifier->name }} · {{ $material->verified_at?->format('Y-m-d H:i') }}</div>@endif
                    </td>
                    <td>
                        @if($material->dispensed_at)
                            {{ $material->actual_quantity }} {{ $material->unit }}
                            <div class="small text-muted">{{ $material->dispenser?->name }}</div>
                        @else
                            <span class="text-muted">لم يُصرف</span>
                        @endif
                    </td>
                    <td>
                        @if($material->difference_pct !== null)
                            <span class="badge bg-{{ abs((float) $material->difference_pct) > (float) $material->tolerance ? 'danger' : 'success' }}">
                                {{ $material->difference_pct }}%
                            </span>
                        @else
                            —
                        @endif
                    </td>
                    <td class="text-nowrap">
                        @if($canVerifyMaterials && $batch->status === 'in_progress')
                            @if($material->verification_status !== 'verified')
                            <form method="POST" action="{{ route('batches.materials.verify', [$batch, $material]) }}" class="d-inline-flex gap-1 mb-1">
                                @csrf
                                <input name="lot_number" value="{{ $material->lot_number }}" class="form-control form-control-sm" style="width:120px" placeholder="اللوت" required>
                                <button class="btn btn-sm btn-outline-success">تحقق</button>
                            </form>
                            @endif
                            @if($material->verification_status === 'verified')
                            <form method="POST" action="{{ route('batches.materials.dispense', [$batch, $material]) }}" class="d-inline-flex gap-1">
                                @csrf
                                <input type="hidden" name="required_quantity" value="{{ $material->theoretical_quantity }}">
                                <input name="actual_quantity" type="number" step="0.001" min="0.001" class="form-control form-control-sm" style="width:100px" placeholder="الفعلي" required>
                                <button class="btn btn-sm btn-outline-primary">صرف</button>
                            </form>
                            @endif
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center text-muted">لا توجد مواد مضافة</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($canVerifyMaterials && $batch->status === 'in_progress')
    <div class="card-body border-top">
        <form method="POST" action="{{ route('batches.materials.store', $batch) }}" class="row g-2">
            @csrf
            <div class="col-md-3">
                <select name="raw_material_id" class="form-select form-select-sm" required>
                    <option value="">اختر المادة...</option>
                    @foreach($materials as $material)
                    <option value="{{ $material->id }}">{{ $material->name }} ({{ $material->code }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><input name="lot_number" class="form-control form-control-sm" placeholder="اللوت"></div>
            <div class="col-md-2"><input name="theoretical_quantity" type="number" step="0.001" min="0.001" class="form-control form-control-sm" placeholder="الكمية المطلوبة" required></div>
            <div class="col-md-1"><input name="tolerance" type="number" step="0.01" min="0" value="2" class="form-control form-control-sm" placeholder="±%"></div>
            <div class="col-md-1"><input name="unit" class="form-control form-control-sm" placeholder="الوحدة"></div>
            <div class="col-md-3"><button class="btn btn-sm btn-primary">إضافة مادة للتحقق</button></div>
        </form>
    </div>
    @endif
</div>

<div class="card mb-3">
    <div class="card-header"><h2 class="h6 mb-0">المعدات: التحقق والاعتماد للاستخدام</h2></div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>المعدة</th><th>النوع</th><th>التأهيل</th><th>المعايرة حتى</th><th>التحقق</th><th>السبب</th><th></th></tr></thead>
            <tbody>
                @forelse($batch->equipment as $batchEquipment)
                <tr>
                    <td>{{ $batchEquipment->equipment?->name }} <span class="text-muted small">({{ $batchEquipment->equipment?->code }})</span></td>
                    <td>{{ $batchEquipment->equipment?->type }}</td>
                    <td>
                        <span class="badge bg-{{ $batchEquipment->equipment?->qualification_status === 'qualified' ? 'success' : 'danger' }}">
                            {{ $batchEquipment->equipment?->qualification_status === 'qualified' ? 'مؤهلة' : 'غير مؤهلة' }}
                        </span>
                    </td>
                    <td>{{ $batchEquipment->equipment?->calibration_due_date?->format('Y-m-d') ?? '—' }}</td>
                    <td>
                        <span class="badge bg-{{ $batchEquipment->verification_status === 'verified' ? 'success' : ($batchEquipment->verification_status === 'rejected' ? 'danger' : 'secondary') }}">
                            {{ $batchEquipment->verification_status === 'verified' ? 'محقّقة ومعتمدة' : ($batchEquipment->verification_status === 'rejected' ? 'مرفوضة' : 'قيد الانتظار') }}
                        </span>
                        @if($batchEquipment->verifier)<div class="small text-muted">{{ $batchEquipment->verifier->name }} · {{ $batchEquipment->verified_at?->format('Y-m-d H:i') }}</div>@endif
                    </td>
                    <td class="small text-danger">{{ $batchEquipment->verification_notes }}</td>
                    <td>
                        @if($canVerifyEquipment && $batch->status === 'in_progress' && $batchEquipment->verification_status !== 'verified')
                        <form method="POST" action="{{ route('batches.equipment.verify', [$batch, $batchEquipment]) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-success">تحقق واعتماد</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-muted">لا توجد معدات مرتبطة</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($canVerifyEquipment && $batch->status === 'in_progress')
    <div class="card-body border-top">
        <form method="POST" action="{{ route('batches.equipment.store', $batch) }}" class="row g-2">
            @csrf
            <div class="col-md-4">
                <select name="equipment_id" class="form-select form-select-sm" required>
                    <option value="">اختر المعدة...</option>
                    @foreach($equipment as $item)
                    <option value="{{ $item->id }}">{{ $item->name }} ({{ $item->code }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><input name="usage_date" type="date" value="{{ now()->toDateString() }}" class="form-control form-control-sm"></div>
            <div class="col-md-4"><button class="btn btn-sm btn-primary">إضافة معدة للتحقق</button></div>
        </form>
    </div>
    @endif
</div>

@php
    $requiredIpcStatus = [];
    foreach ($batch->workflowSteps as $ipcStep) {
        foreach ($ipcStep->ipc_requirements ?? [] as $ipcReq) {
            $ipcParam = $ipcReq['parameter'] ?? null;
            if ($ipcParam === null) continue;
            $ipcRecord = $batch->ipcControls
                ->where('workflow_step_id', $ipcStep->id)
                ->where('parameter', $ipcParam)
                ->first();
            $requiredIpcStatus[] = ['step' => $ipcStep, 'requirement' => $ipcReq, 'record' => $ipcRecord];
        }
    }
@endphp
<div class="card mb-3">
    <div class="card-header"><h2 class="h6 mb-0">ضوابط أثناء التشغيل (IPC)</h2></div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>الخطوة</th><th>المعلمة</th><th>الحدود</th><th>القيمة الفعلية</th><th>النتيجة</th><th>المستخدم</th><th>التوقيت</th></tr></thead>
            <tbody>
                @forelse($batch->ipcControls as $ipc)
                <tr>
                    <td>{{ $ipc->workflowStep?->name ?? 'على مستوى التشغيلة' }}</td>
                    <td>{{ $ipc->parameter }}</td>
                    <td>
                        @if($ipc->min_value !== null || $ipc->max_value !== null)
                            {{ $ipc->min_value }} – {{ $ipc->max_value }}
                            @if($ipc->target !== null)<span class="text-muted">(الهدف: {{ $ipc->target }})</span>@endif
                        @else
                            <span class="text-muted">بلا حدود</span>
                        @endif
                    </td>
                    <td>{{ $ipc->actual_value }}</td>
                    <td><span class="badge bg-{{ $ipc->result === 'pass' ? 'success' : 'danger' }}">{{ $ipc->result === 'pass' ? 'ناجح' : 'فاشل' }}</span></td>
                    <td>{{ $ipc->performer?->name }}</td>
                    <td>{{ $ipc->performed_at?->format('Y-m-d H:i') }}</td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-muted">لا توجد ضوابط مسجلة</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if(count($requiredIpcStatus) > 0)
    <div class="card-body border-top">
        <h3 class="h6 text-muted">متطلبات الضوابط المطلوبة</h3>
        <div class="table-responsive">
            <table class="table table-sm mb-0 align-middle">
                <thead><tr><th>الخطوة</th><th>المعلمة</th><th>الحدود</th><th>الحالة</th></tr></thead>
                <tbody>
                    @foreach($requiredIpcStatus as $item)
                    @php($record = $item['record'])
                    @php($status = $record
                        ? ($record->result === 'pass' ? 'pass' : 'fail')
                        : 'missing')
                    <tr>
                        <td>{{ $item['step']->step_number }}. {{ $item['step']->name }}</td>
                        <td>{{ $item['requirement']['parameter'] }}</td>
                        <td>{{ $item['requirement']['min_value'] }} – {{ $item['requirement']['max_value'] }}</td>
                        <td>
                            @if($status === 'pass')
                                <span class="badge bg-success">مسجل — ناجح</span>
                            @elseif($status === 'fail')
                                <span class="badge bg-danger">مسجل — فاشل</span>
                            @else
                                <span class="badge bg-secondary">غير مسجل</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @if($canManageIpc && $batch->status === 'in_progress')
    <div class="card-body border-top">
        <form method="POST" action="{{ route('batches.ipc.store', $batch) }}" class="row g-2">
            @csrf
            <div class="col-md-3">
                <select name="workflow_step_id" class="form-select form-select-sm">
                    <option value="">على مستوى التشغيلة (بدون خطوة)</option>
                    @foreach($batch->workflowSteps->filter(fn ($s) => ! empty($s->ipc_requirements)) as $ipcStep)
                    <option value="{{ $ipcStep->id }}">{{ $ipcStep->step_number }}. {{ $ipcStep->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3"><input name="parameter" class="form-control form-control-sm" placeholder="اسم المعلمة" required></div>
            <div class="col-md-2"><input name="actual_value" type="number" step="0.001" class="form-control form-control-sm" placeholder="القيمة الفعلية"></div>
            <div class="col-md-2"><input name="remarks" class="form-control form-control-sm" placeholder="ملاحظات"></div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">تسجيل الضابط</button></div>
        </form>
    </div>
    @endif
</div>

<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h2 class="h6 mb-0">الانحرافات</h2></div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>الكود</th><th>العنوان</th><th>الخطورة</th><th>الحالة</th></tr></thead>
                    <tbody>
                        @forelse($batch->deviations as $deviation)
                        <tr>
                            <td>{{ $deviation->deviation_code }}</td>
                            <td>{{ $deviation->title }}</td>
                            <td><span class="badge bg-{{ $deviation->severity === 'critical' ? 'danger' : ($deviation->severity === 'major' ? 'warning' : 'secondary') }}">{{ $deviation->severity }}</span></td>
                            <td><span class="badge bg-{{ $deviation->status === 'closed' || $deviation->status === 'resolved' ? 'success' : 'warning' }}">{{ $deviation->status }}</span></td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="text-center text-muted">لا توجد انحرافات</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h2 class="h6 mb-0">التوقيعات الإلكترونية</h2></div>
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>النوع</th><th>المستخدم</th><th>الغرض</th><th>التوقيت</th></tr></thead>
                    <tbody>
                        @forelse($batch->signatures as $signature)
                        <tr>
                            <td>{{ $signature->signature_type }}</td>
                            <td>{{ $signature->name }}</td>
                            <td class="small">{{ $signature->purpose }}</td>
                            <td>{{ $signature->signed_at?->format('Y-m-d H:i') }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="text-center text-muted">لا توجد توقيعات</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($batch->status === 'qa_review' && $canReview)
            <div class="card-body border-top">
                <p class="small text-muted mb-2">اعتماد السجل يتم عبر مراجعة Batch المحسوبة خادمياً.</p>
                <a href="{{ route('batches.review.show', $batch) }}" class="btn btn-sm btn-success">فتح مراجعة Batch</a>
            </div>
            @endif
        </div>
    </div>
</div>

@section('scripts')
<script>
document.getElementById('transition_select')?.addEventListener('change', function() {
    document.getElementById('transition_to').value = this.value;
    document.getElementById('transition_btn').disabled = !this.value;
    const password = document.getElementById('transition_password');
    if (!password) return;
    if (this.value === 'closed') {
        password.classList.remove('d-none');
        password.required = true;
    } else {
        password.classList.add('d-none');
        password.required = false;
        password.value = '';
    }
});
</script>
@endsection
@endsection
