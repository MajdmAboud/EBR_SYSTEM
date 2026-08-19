<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>السجل الإلكتروني النهائي — {{ $batch->batch_number }}</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/css/bootstrap.rtl.min.css') }}">
    <style>
        body { color: #1e293b; }
        .record-document { max-width: 210mm; margin: 0 auto; padding: 1rem; }
        .record-document h2 {
            font-size: 1rem; font-weight: 700; color: #0f2744;
            border-inline-start: 4px solid #1d5fa6; padding-inline-start: .6rem; margin-bottom: .6rem;
        }
        .record-table th { background: #f4f7fb; }
        .record-sub-block { border: 1px solid #dde3ec; border-radius: .4rem; padding: .7rem; margin-bottom: .7rem; }
        .record-banner { border-radius: .4rem; }
        .record-section { margin-bottom: 1.3rem; page-break-inside: avoid; }
        @media print {
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .record-section { page-break-inside: avoid; }
            .table-bordered > :not(caption) > * > * { border-color: #d0d7e2; }
        }
    </style>
</head>
<body>
@include('batches.partials.record_body', [
    'batch' => $batch,
    'summary' => $summary,
    'finalized' => $finalized,
    'audit' => $audit,
    'canAudit' => auth()->user()->hasPermission('audit.view'),
    'printMode' => true,
])
</body>
</html>
