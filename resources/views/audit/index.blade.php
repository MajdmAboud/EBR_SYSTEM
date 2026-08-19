@extends('layouts.app')

@section('title', 'سجل التدقيق')
@section('nav-audit', 'active')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4">سجل التدقيق</h1>
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th>التوقيت</th>
                    <th>المستخدم</th>
                    <th>الكيان</th>
                    <th>الإجراء</th>
                    <th>الوصف</th>
                </tr>
            </thead>
            <tbody>
                @forelse($trails as $trail)
                <tr>
                    <td>{{ $trail->created_at->format('Y-m-d H:i:s') }}</td>
                    <td>{{ $trail->user?->name ?? 'نظام' }}</td>
                    <td class="small">{{ $trail->entity_type }}#{{ $trail->entity_id }}</td>
                    <td><span class="badge bg-secondary">{{ $trail->action }}</span></td>
                    <td class="small">{{ $trail->description }}</td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-muted">لا توجد سجلات</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($trails->hasPages())<div class="card-footer">{{ $trails->links() }}</div>@endif
</div>
@endsection
