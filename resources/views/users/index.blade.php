@extends('layouts.app')

@section('title', 'المستخدمون')
@section('nav-users', 'active')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4">المستخدمون</h1>
    <div class="d-flex gap-2">
        <a href="{{ route('roles.index') }}" class="btn btn-outline-primary">الأدوار والصلاحيات</a>
        <a href="{{ route('users.create') }}" class="btn btn-primary">مستخدم جديد</a>
    </div>
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th>الاسم</th>
                    <th>البريد</th>
                    <th>الدور</th>
                    <th>الحالة</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $user)
                <tr>
                    <td>{{ $user->name }}</td>
                    <td>{{ $user->email }}</td>
                    <td>{{ $user->role?->label }}</td>
                    <td><span class="badge bg-{{ $user->is_active ? 'success' : 'danger' }}">{{ $user->is_active ? 'نشط' : 'معطل' }}</span></td>
                    <td class="text-end">
                        <a href="{{ route('users.edit', $user) }}" class="btn btn-sm btn-outline-primary">تعديل</a>
                        @if($user->id !== auth()->id())
                        <form method="POST" action="{{ route('users.toggle', $user) }}" class="d-inline">
                            @csrf
                            <button class="btn btn-sm btn-outline-{{ $user->is_active ? 'danger' : 'success' }}">{{ $user->is_active ? 'تعطيل' : 'تفعيل' }}</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-muted">لا يوجد مستخدمون</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($users->hasPages())<div class="card-footer">{{ $users->links() }}</div>@endif
</div>
@endsection
