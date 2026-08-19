@extends('layouts.app')

@section('title', 'الرئيسية')

@section('content')
<div class="text-center py-5">
    <h1 class="h3 mb-3">نظام السجل الإلكتروني للتحضيرة (EBR)</h1>
    <p class="text-muted">أتمتة سجل التحضيرة الورقي وتحويله إلى سجل إلكتروني</p>
    <a href="{{ route('login') }}" class="btn btn-primary">تسجيل الدخول</a>
</div>
@endsection
