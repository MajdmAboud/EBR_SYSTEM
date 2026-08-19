@php
    $statusBadges = [
        'draft' => 'secondary', 'in_progress' => 'info', 'qc' => 'primary',
        'qa_review' => 'warning', 'approved' => 'success', 'rejected' => 'danger',
        'on_hold' => 'dark', 'closed' => 'success',
    ];
    $statusLabels = [
        'draft' => 'مسودة', 'in_progress' => 'قيد التنفيذ', 'qc' => 'مراجعة QC',
        'qa_review' => 'مراجعة QA', 'approved' => 'معتمد', 'rejected' => 'مرفوض',
        'on_hold' => 'معلق', 'closed' => 'مغلق',
    ];
    $signatureLabels = [
        'execution' => 'توقيع تنفيذ',
        'qc' => 'توقيع مراجعة QC',
        'approval' => 'توقيع اعتماد QA',
        'rejection' => 'توقيع رفض',
        'deviation_closure' => 'توقيع إغلاق انحراف',
        'batch_closure' => 'توقيع إغلاق سجل',
    ];
    $signableLabels = [
        'BatchReview' => 'مراجعة Batch',
        'QcResult' => 'نتيجة فحص QC',
        'Deviation' => 'انحراف',
        'BatchStepExecution' => 'تنفيذ خطوة',
    ];
    $snap = $batch->snapshot;
    $productCode = $snap['product_code'] ?? $batch->product?->code;
    $productName = $snap['product_name'] ?? $batch->product?->name;
    $productStrength = $snap['product_strength'] ?? $batch->product?->strength;
    $productUnit = $snap['product_unit'] ?? $batch->product?->unit;
    $summaryFlags = $summary['flags'] ?? [];
    $flagLabels = [
        'materials_ok' => 'المواد', 'equipment_ok' => 'المعدات', 'steps_ok' => 'خطوات التصنيع',
        'ipc_ok' => 'الضوابط IPC', 'qc_ok' => 'فحوصات الجودة', 'deviations_ok' => 'الانحرافات',
        'reconciliation_ok' => 'الموازنة', 'audit_ok' => 'سجل التدقيق',
    ];
    $review = $batch->review;
    $reconciliation = $batch->reconciliation;
@endphp

<div class="record-document" dir="rtl">
    @if(! empty($printMode))
    <div class="record-doc-header d-flex justify-content-between mb-3">
        <div>
            <h1 class="h4 mb-0">السجل الإلكتروني النهائي للتحضيرة (Final Electronic Batch Record)</h1>
            <div class="text-muted small">EBR — نظام السجل الإلكتروني للتحضيرة</div>
        </div>
        <div class="text-start small">
            <div>رقم السجل: <strong>{{ $batch->batch_number }}</strong></div>
            <div>تاريخ الإنشاء: {{ $batch->created_at?->format('Y-m-d H:i') }}</div>
            <div>أنشأه: {{ $batch->creator?->name }}</div>
        </div>
    </div>
    @else
    <div class="page-heading">
        <h1>السجل الإلكتروني النهائي للتحضيرة</h1>
        <div class="d-flex gap-2 no-print">
            <a href="{{ route('batches.record.print', $batch) }}" class="btn btn-sm btn-outline-primary">نسخة للطباعة</a>
            <a href="{{ route('batches.show', $batch) }}" class="btn btn-sm btn-link">عرض التشغيلة</a>
        </div>
    </div>
    @endif

    {{-- شارة النهائية --}}
    <div class="alert {{ $finalized['finalized'] ? 'alert-success' : 'alert-warning' }} record-banner">
        @if($finalized['finalized'])
            <strong>FINALIZED</strong> — السجل نهائي ومكتمل (تمت المراجعة والاعتماد).
        @else
            <strong>NOT FINALIZED</strong> — هذا العرض لا يمثل السجل النهائي.
            <ul class="mb-0 mt-1 small">
                @forelse($finalized['reasons'] as $reason)
                <li>{{ $reason }}</li>
                @empty
                <li>بيانات السجل غير مكتملة.</li>
                @endforelse
            </ul>
        @endif
    </div>

    {{-- 1. بيانات التحضيرة --}}
    <section class="record-section">
        <h2>1. بيانات التحضيرة</h2>
        <table class="table record-table table-bordered mb-0">
            <tbody>
                <tr>
                    <th>رقم السجل</th><td>{{ $batch->batch_number }}</td>
                    <th>الحالة</th><td><span class="badge bg-{{ $statusBadges[$batch->status] ?? 'secondary' }}">{{ $statusLabels[$batch->status] ?? $batch->status }}</span></td>
                </tr>
                <tr>
                    <th>الكمية المخططة</th><td>{{ $batch->planned_quantity }} {{ $batch->unit }}</td>
                    <th>تاريخ التصنيع</th><td>{{ $batch->manufacture_date?->format('Y-m-d') }}</td>
                </tr>
                <tr>
                    <th>تاريخ الانتهاء</th><td>{{ $batch->expiry_date?->format('Y-m-d') }}</td>
                    <th>أنشأه</th><td>{{ $batch->creator?->name }}</td>
                </tr>
                <tr>
                    <th>تاريخ الإنشاء</th><td>{{ $batch->created_at?->format('Y-m-d H:i') }}</td>
                    <th>آخر تحديث</th><td>{{ $batch->updated_at?->format('Y-m-d H:i') }}</td>
                </tr>
            </tbody>
        </table>
        @if($batch->notes)<div class="small text-muted mt-1">ملاحظات: {{ $batch->notes }}</div>@endif
    </section>

    {{-- 2. منتج التحضيرة (Snapshot) --}}
    <section class="record-section">
        <h2>2. منتج التحضيرة (Snapshot تاريخي)</h2>
        <div class="small text-muted mb-1">البيانات أدناه كما كانت عند إنشاء السجل — لا تتأثر بتغييرات بيانات المنتج الأساسية لاحقاً.</div>
        <table class="table record-table table-bordered mb-0">
            <tbody>
                <tr><th>كود المنتج</th><td>{{ $productCode }}</td><th>اسم المنتج</th><td>{{ $productName }}</td></tr>
                <tr><th>التركيز</th><td>{{ $productStrength }}</td><th>الوحدة</th><td>{{ $productUnit }}</td></tr>
                @if(! empty($snap['captured_at']))
                <tr><th>وقت الالتقاط</th><td colspan="3">{{ $snap['captured_at'] }}</td></tr>
                @endif
            </tbody>
        </table>
        @if(! empty($snap['qc_requirements']))
        <h3 class="h6 mt-2">متطلبات فحص الجودة الملتقطة عند الإنشاء</h3>
        <table class="table table-sm record-table table-bordered mb-0">
            <thead><tr><th>الاختبار</th><th>المعيار</th><th>الطريقة</th></tr></thead>
            <tbody>
                @foreach($snap['qc_requirements'] as $req)
                <tr><td>{{ $req['test_name'] ?? '—' }}</td><td>{{ $req['specification'] ?? '—' }}</td><td>{{ $req['method'] ?? '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </section>

    {{-- 3. المواد --}}
    <section class="record-section">
        <h2>3. المواد الخام: التحقق والصرف</h2>
        <div class="table-responsive">
            <table class="table table-sm record-table table-bordered mb-0 align-middle">
                <thead>
                    <tr>
                        <th>الكود</th><th>المادة</th><th>اللوت</th><th>المطلوب</th><th>الفعلي</th>
                        <th>الفرق</th><th>الفرق %</th><th>التسامح</th><th>التحقق</th><th>بواسطة</th><th>الصرف</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($batch->materials as $material)
                    <tr>
                        <td>{{ $material->rawMaterial?->code ?? '—' }}</td>
                        <td>{{ $material->rawMaterial?->name ?? '—' }}</td>
                        <td>{{ $material->lot_number }}</td>
                        <td>{{ $material->theoretical_quantity }} {{ $material->unit }}</td>
                        <td>{{ $material->actual_quantity ?? '—' }}</td>
                        <td>{{ $material->difference ?? '—' }}</td>
                        <td>
                            @if($material->difference_pct !== null)
                                <span class="badge bg-{{ abs((float) $material->difference_pct) > (float) $material->tolerance ? 'danger' : 'success' }}">{{ $material->difference_pct }}%</span>
                            @else — @endif
                        </td>
                        <td>±{{ $material->tolerance }}%</td>
                        <td>
                            @if($material->verification_status === 'verified')
                                <span class="badge bg-success">PASS</span>
                            @elseif($material->verification_status === 'rejected')
                                <span class="badge bg-danger">REJECTED</span>
                            @else
                                <span class="badge bg-secondary">PENDING</span>
                            @endif
                        </td>
                        <td class="small">
                            @if($material->verifier)
                                {{ $material->verifier->name }}<br>
                                <span class="text-muted">{{ $material->verified_at?->format('Y-m-d H:i') }}</span>
                            @else — @endif
                        </td>
                        <td class="small">
                            @if($material->dispensed_at)
                                {{ $material->dispenser?->name ?? '—' }}<br>
                                <span class="text-muted">{{ $material->dispensed_at->format('Y-m-d H:i') }}</span>
                            @else
                                <span class="text-muted">لم يُصرف</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="11" class="text-center text-muted">لا توجد مواد مرتبطة بالتشغيلة</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- 4. المعدات --}}
    <section class="record-section">
        <h2>4. المعدات المستخدمة</h2>
        <div class="table-responsive">
            <table class="table table-sm record-table table-bordered mb-0 align-middle">
                <thead>
                    <tr><th>الكود</th><th>المعدة</th><th>التأهيل</th><th>المعايرة</th><th>التحقق</th><th>بواسطة</th></tr>
                </thead>
                <tbody>
                    @forelse($batch->equipment as $batchEquipment)
                    <tr>
                        <td>{{ $batchEquipment->equipment?->code ?? '—' }}</td>
                        <td>{{ $batchEquipment->equipment?->name ?? '—' }}</td>
                        <td>
                            <span class="badge bg-{{ $batchEquipment->equipment?->qualification_status === 'qualified' ? 'success' : 'danger' }}">
                                {{ $batchEquipment->equipment?->qualification_status === 'qualified' ? 'مؤهلة' : 'غير مؤهلة' }}
                            </span>
                        </td>
                        <td>
                            {{ $batchEquipment->equipment?->calibration_due_date?->format('Y-m-d') ?? 'لا توجد بيانات معايرة' }}
                            <span class="badge bg-{{ $batchEquipment->equipment?->isCalibrationValid() ? 'success' : 'danger' }}">{{ $batchEquipment->equipment?->isCalibrationValid() ? 'سارية' : 'منتهية' }}</span>
                        </td>
                        <td>
                            @if($batchEquipment->verification_status === 'verified')
                                <span class="badge bg-success">PASS</span>
                            @elseif($batchEquipment->verification_status === 'rejected')
                                <span class="badge bg-danger">REJECTED</span>
                            @else
                                <span class="badge bg-secondary">PENDING</span>
                            @endif
                        </td>
                        <td class="small">
                            @if($batchEquipment->verifier)
                                {{ $batchEquipment->verifier->name }}<br>
                                <span class="text-muted">{{ $batchEquipment->verified_at?->format('Y-m-d H:i') }}</span>
                            @else — @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="text-center text-muted">لا توجد معدات مرتبطة بالتشغيلة</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- 5. جاهزية الخط --}}
    <section class="record-section">
        <h2>5. جاهزية الخط (Line Clearance)</h2>
        @if($batch->lineClearance)
        @php($clearance = $batch->lineClearance)
        <div class="table-responsive">
            <table class="table table-sm record-table table-bordered mb-0 align-middle">
                <thead><tr><th>بند الفحص</th><th>الحالة الفعلية</th></tr></thead>
                <tbody>
                    @foreach($clearance->checklist ?? [] as $item)
                    <tr>
                        <td>{{ $item['label'] ?? $item['key'] }}</td>
                        <td>
                            @if(! empty($item['checked']))
                                <span class="badge bg-success">مطابق</span>
                            @else
                                <span class="badge bg-danger">غير مطابق</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <table class="table record-table table-bordered mt-2 mb-0">
            <tbody>
                <tr>
                    <th>الحالة</th><td><span class="badge bg-{{ $clearance->status === 'approved' ? 'success' : 'warning' }}">{{ $clearance->status === 'approved' ? 'معتمدة' : $clearance->status }}</span></td>
                    <th>أكّدها</th><td>{{ $clearance->confirmer?->name ?? '—' }} <span class="text-muted small">{{ $clearance->confirmed_at?->format('Y-m-d H:i') }}</span></td>
                    <th>اعتمدها</th><td>{{ $clearance->verifier?->name ?? '—' }} <span class="text-muted small">{{ $clearance->verified_at?->format('Y-m-d H:i') }}</span></td>
                </tr>
                @if($clearance->remarks)
                <tr><th>ملاحظات</th><td colspan="5">{{ $clearance->remarks }}</td></tr>
                @endif
            </tbody>
        </table>
        @else
        <div class="text-muted">لم يتم تسجيل جاهزية الخط لهذه التشغيلة.</div>
        @endif
    </section>

    {{-- 6. خطوات التصنيع --}}
    <section class="record-section">
        <h2>6. خطوات التصنيع والتنفيذ</h2>
        @forelse($batch->workflowSteps as $step)
        <div class="record-sub-block">
            <h3 class="h6">{{ $step->step_number }}. {{ $step->name }}</h3>
            @if($step->instructions)<div class="small text-muted mb-1">{{ $step->instructions }}</div>@endif
            <div class="table-responsive">
                <table class="table table-sm record-table table-bordered mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>حالة التنفيذ</th><th>نفّذها</th><th>البداية</th><th>النهاية</th><th>المدة</th>
                            <th>المدخل</th><th>المخرج</th><th>درجة الحرارة</th><th>القيمة</th><th>التحقق</th><th>المعدة</th><th>ملاحظات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($step->executions as $execution)
                        <tr>
                            <td>
                                <span class="badge bg-{{ $execution->validation_status === 'oos' ? 'danger' : 'success' }}">
                                    {{ $execution->validation_status === 'oos' ? 'OOS — خارج الحدود' : 'WITHIN — ضمن الحدود' }}
                                </span>
                            </td>
                            <td>{{ $execution->executor?->name ?? '—' }}</td>
                            <td class="small">{{ $execution->started_at?->format('Y-m-d H:i') }}</td>
                            <td class="small">{{ $execution->completed_at?->format('Y-m-d H:i') }}</td>
                            <td>{{ $execution->duration_minutes ?? '—' }}</td>
                            <td>{{ $execution->input_quantity ?? '—' }}</td>
                            <td>{{ $execution->output_quantity ?? '—' }}</td>
                            <td>{{ $execution->temperature ?? '—' }}</td>
                            <td>{{ $execution->actual_value ?? '—' }}</td>
                            <td>{{ $execution->equipment?->name ?? '—' }}</td>
                            <td class="small">{{ $execution->remarks ?? $execution->input_notes ?? $execution->output_notes ?? '—' }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="12" class="text-center text-muted">لم يُنفَّذ بعد</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @empty
        <div class="text-muted">لا توجد خطوات عمل لهذه التشغيلة.</div>
        @endforelse
    </section>

    {{-- 7. IPC --}}
    <section class="record-section">
        <h2>7. الضوابط أثناء التشغيل (IPC)</h2>
        <div class="table-responsive">
            <table class="table table-sm record-table table-bordered mb-0 align-middle">
                <thead>
                    <tr><th>الخطوة</th><th>المعلمة</th><th>الهدف</th><th>الحد الأدنى</th><th>الحد الأقصى</th><th>القيمة الفعلية</th><th>النتيجة</th><th>سجّلها</th><th>التوقيت</th></tr>
                </thead>
                <tbody>
                    @forelse($batch->ipcControls as $ipc)
                    <tr>
                        <td>{{ $ipc->workflowStep?->name ?? 'على مستوى التشغيلة' }}</td>
                        <td>{{ $ipc->parameter }}</td>
                        <td>{{ $ipc->target ?? '—' }}</td>
                        <td>{{ $ipc->min_value ?? '—' }}</td>
                        <td>{{ $ipc->max_value ?? '—' }}</td>
                        <td>{{ $ipc->actual_value ?? '—' }}</td>
                        <td><span class="badge bg-{{ $ipc->result === 'pass' ? 'success' : 'danger' }}">{{ $ipc->result === 'pass' ? 'PASS' : 'FAIL' }}</span></td>
                        <td>{{ $ipc->performer?->name ?? '—' }}</td>
                        <td class="small">{{ $ipc->performed_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="9" class="text-center text-muted">لا توجد ضوابط IPC مسجلة</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- 8. QC --}}
    <section class="record-section">
        <h2>8. فحوصات الجودة (QC)</h2>
        <div class="table-responsive">
            <table class="table table-sm record-table table-bordered mb-0 align-middle">
                <thead>
                    <tr><th>الاختبار</th><th>المعيار</th><th>النتيجة الفعلية</th><th>الحالة</th><th>الفحص</th><th>التوقيت</th><th>المراجعة</th><th>وقت المراجعة</th></tr>
                </thead>
                <tbody>
                    @forelse($batch->qcResults as $result)
                    <tr>
                        <td>{{ $result->test_name }}</td>
                        <td>{{ $result->specification }}</td>
                        <td>{{ $result->result_value }} {{ $result->unit }}</td>
                        <td>
                            @if($result->status === 'pass')
                                <span class="badge bg-success">PASS</span>
                            @elseif($result->status === 'fail')
                                <span class="badge bg-danger">FAIL</span>
                            @else
                                <span class="badge bg-secondary">PENDING</span>
                            @endif
                        </td>
                        <td>{{ $result->tester?->name ?? '—' }}</td>
                        <td class="small">{{ $result->tested_at?->format('Y-m-d H:i') }}</td>
                        <td>
                            @if($result->reviewed_by !== null)
                                <span class="badge bg-success">REVIEWED</span> {{ $result->reviewer?->name ?? '' }}
                            @else
                                <span class="badge bg-secondary">NOT REVIEWED</span>
                            @endif
                        </td>
                        <td class="small">{{ $result->reviewed_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="text-center text-muted">لا توجد نتائج فحص جودة</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- 9. الانحرافات --}}
    <section class="record-section">
        <h2>9. الانحرافات</h2>
        @if($batch->deviations->isEmpty())
        <div class="text-muted">No Deviations recorded — لا توجد انحرافات مسجلة.</div>
        @else
        <div class="table-responsive">
            <table class="table table-sm record-table table-bordered mb-0 align-middle">
                <thead>
                    <tr><th>المعرف</th><th>المصدر</th><th>الوصف</th><th>الحالة</th><th>التحقيق</th><th>الحل</th><th>المراجع</th><th>الإغلاق</th><th>أغلقها</th><th>وقت الإغلاق</th></tr>
                </thead>
                <tbody>
                    @foreach($batch->deviations as $deviation)
                    <tr>
                        <td>{{ $deviation->deviation_code }}</td>
                        <td>{{ $deviation->relatable_type ? 'مصدر: '.class_basename($deviation->relatable_type) : 'السجل (Batch)' }}</td>
                        <td class="small">{{ $deviation->title }} — {{ $deviation->description }}</td>
                        <td><span class="badge bg-{{ $deviation->status === 'closed' ? 'success' : 'warning' }}">{{ $deviation->status }}</span></td>
                        <td class="small">{{ $deviation->investigation_notes ?? '—' }}</td>
                        <td class="small">{{ $deviation->resolution_notes ?? '—' }}</td>
                        <td>{{ $deviation->reviewer?->name ?? '—' }}</td>
                        <td class="small">{{ $deviation->review_notes ?? '—' }}</td>
                        <td>{{ $deviation->closer?->name ?? '—' }}</td>
                        <td class="small">{{ $deviation->closed_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>

    {{-- 10. الموازنة --}}
    <section class="record-section">
        <h2>10. الموازنة (Reconciliation)</h2>
        @if($reconciliation)
        <table class="table record-table table-bordered mb-0">
            <tbody>
                <tr><th>المدخلات</th><td>{{ $reconciliation->input_quantity }}</td><th>المخرجات المتوقعة</th><td>{{ $reconciliation->expected_output }}</td></tr>
                <tr><th>المخرجات الفعلية</th><td>{{ $reconciliation->output_quantity }}</td><th>الفاقد</th><td>{{ $reconciliation->waste_quantity ?? 0 }}</td></tr>
                <tr><th>الفرق</th><td>{{ $reconciliation->difference }}</td><th>الفرق %</th><td>{{ $reconciliation->difference_pct }}%</td></tr>
                <tr><th>التسامح المسموح</th><td>{{ $reconciliation->allowed_tolerance }}%</td><th>النتيجة</th><td>
                    <span class="badge bg-{{ $reconciliation->result === 'acceptable' ? 'success' : 'danger' }}">
                        {{ $reconciliation->result === 'acceptable' ? 'ACCEPTABLE' : 'FLAGGED' }}
                    </span>
                </td></tr>
            </tbody>
        </table>
        @else
        <div class="text-muted">لا توجد موازنة مسجلة (أو غير مطلوبة).</div>
        @endif
    </section>

    {{-- 11. مراجعة Batch --}}
    <section class="record-section">
        <h2>11. مراجعة Batch</h2>
        <div class="mb-2">
            <span class="badge bg-{{ ($summary['all_ok'] ?? false) ? 'success' : 'danger' }} fs-6">
                {{ ($summary['all_ok'] ?? false) ? 'READY FOR APPROVAL — جاهز للاعتماد' : 'NOT READY FOR APPROVAL — غير جاهز للاعتماد' }}
            </span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm record-table table-bordered mb-2 align-middle">
                <thead><tr><th>الفحص</th><th>النتيجة المحسوبة</th></tr></thead>
                <tbody>
                    @foreach($flagLabels as $key => $label)
                    <tr>
                        <td>{{ $label }}</td>
                        <td>
                            @if($summaryFlags[$key] ?? false)
                                <span class="badge bg-success">مكتمل</span>
                            @else
                                <span class="badge bg-danger">غير مكتمل</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($review)
        <table class="table record-table table-bordered mb-0">
            <tbody>
                <tr><th>المراجع</th><td>{{ $review->reviewer?->name ?? '—' }}</td><th>القرار</th><td><span class="badge bg-{{ $review->decision === 'approved' ? 'success' : 'danger' }}">{{ $review->decision === 'approved' ? 'اعتماد' : 'رفض' }}</span></td></tr>
                <tr><th>الملاحظات</th><td colspan="3">{{ $review->notes ?? '—' }}</td></tr>
                <tr><th>وقت المراجعة</th><td colspan="3">{{ $review->reviewed_at?->format('Y-m-d H:i') }}</td></tr>
            </tbody>
        </table>
        @else
        <div class="text-muted small">لم تُسجَّل مراجعة Batch بعد.</div>
        @endif
    </section>

    {{-- 12. التوقيعات الإلكترونية --}}
    <section class="record-section">
        <h2>12. التوقيعات الإلكترونية</h2>
        <div class="table-responsive">
            <table class="table table-sm record-table table-bordered mb-0 align-middle">
                <thead><tr><th>النوع</th><th>الإجراء</th><th>المستخدم</th><th>الدور</th><th>التوقيت</th><th>السياق المرتبط</th></tr></thead>
                <tbody>
                    @forelse($batch->signatures as $signature)
                    <tr>
                        <td>{{ $signatureLabels[$signature->signature_type] ?? $signature->signature_type }}</td>
                        <td class="small">{{ $signature->purpose ?? '—' }}</td>
                        <td>{{ $signature->name }}</td>
                        <td>{{ $signature->user?->role?->label ?? '—' }}</td>
                        <td class="small">{{ $signature->signed_at?->format('Y-m-d H:i') }}</td>
                        <td class="small">{{ $signableLabels[class_basename($signature->signable_type ?? '')] ?? ($signature->signable_type ? class_basename($signature->signable_type) : 'السجل (Batch)') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="text-center text-muted">لا توجد توقيعات إلكترونية</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- 13. ملخص سجل التدقيق --}}
    @if(! empty($canAudit))
    <section class="record-section">
        <h2>13. ملخص سجل التدقيق (العمليات الحرجة)</h2>
        <div class="table-responsive">
            <table class="table table-sm record-table table-bordered mb-0 align-middle">
                <thead><tr><th>العملية</th><th>المطلوب</th><th>المسجّل</th><th>الحالة</th></tr></thead>
                <tbody>
                    @foreach($audit as $item)
                    <tr>
                        <td>{{ $item['label'] }}</td>
                        <td>{{ $item['required'] }}</td>
                        <td>{{ $item['found'] }}</td>
                        <td><span class="badge bg-{{ $item['ok'] ? 'success' : 'danger' }}">{{ $item['ok'] ? 'مكتمل' : 'ناقص' }}</span></td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="small text-muted mt-1 no-print">
            <a href="{{ route('audit.index') }}">فتح سجل التدقيق الكامل</a>
        </div>
    </section>
    @endif

    {{-- 14. الحالة النهائية --}}
    <section class="record-section">
        <h2>14. الحالة النهائية للسجل</h2>
        <table class="table record-table table-bordered mb-0">
            <tbody>
                <tr>
                    <th>حالة التشغيلة</th><td><span class="badge bg-{{ $statusBadges[$batch->status] ?? 'secondary' }} fs-6">{{ $statusLabels[$batch->status] ?? $batch->status }}</span></td>
                    <th>وضع السجل الإلكتروني</th><td><span class="badge bg-{{ $finalized['finalized'] ? 'success' : 'warning' }} fs-6">{{ $finalized['finalized'] ? 'FINALIZED — نهائي' : 'NOT FINALIZED — غير نهائي' }}</span></td>
                </tr>
            </tbody>
        </table>
        @if($batch->status === 'closed')
        <div class="small text-muted mt-1">السجل مغلق: لا يجوز تعديل البيانات الحرجة أو مراجعات الجودة أو الانحرافات أو التوقيعات بعد الإغلاق.</div>
        @endif
    </section>

    <div class="record-footer small text-muted mt-3 pt-2 border-top no-print">
        البيانات المعروضة مقروءة من قاعدة البيانات ومن Snapshot السجل عند الإنشاء. آخر تحديث: {{ now()->format('Y-m-d H:i') }}
    </div>
</div>

@if(empty($printMode))
<style>
    .record-document .record-section { margin-bottom: 1.4rem; }
    .record-document h2 {
        font-size: 1rem; font-weight: 700; color: #0f2744;
        border-inline-start: 4px solid var(--ebr-primary); padding-inline-start: .6rem; margin-bottom: .6rem;
    }
    .record-table th { background: #f4f7fb; width: 16%; }
    .record-table td { background: #fff; }
    .record-sub-block { border: 1px solid #eef1f6; border-radius: .5rem; padding: .8rem; margin-bottom: .8rem; }
    .record-sub-block h3 { color: #164a80; }
    .record-banner { border-radius: .6rem; }
</style>
@endif
