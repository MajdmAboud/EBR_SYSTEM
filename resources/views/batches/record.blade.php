@extends('layouts.app')

@section('title', 'السجل الإلكتروني النهائي — '.$batch->batch_number)
@section('nav-batches', 'active')

@section('content')
@include('batches.partials.record_body', [
    'batch' => $batch,
    'summary' => $summary,
    'finalized' => $finalized,
    'audit' => $audit,
    'canAudit' => auth()->user()->hasPermission('audit.view'),
    'printMode' => false,
])
@endsection
