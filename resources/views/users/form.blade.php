@extends('layouts.app')

@section('title', $user ? 'تعديل مستخدم' : 'مستخدم جديد')
@section('nav-users', 'active')

@section('content')
<div class="card">
    <div class="card-header"><h1 class="h5 mb-0">{{ $user ? 'تعديل المستخدم' : 'مستخدم جديد' }}</h1></div>
    <div class="card-body">
        <form method="POST" action="{{ $user ? route('users.update', $user) : route('users.store') }}">
            @csrf
            @if($user)@method('PUT')@endif
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label">الاسم *</label><input name="name" class="form-control" value="{{ old('name', $user?->name) }}" required></div>
                <div class="col-md-6"><label class="form-label">البريد الإلكتروني *</label><input name="email" type="email" class="form-control" value="{{ old('email', $user?->email) }}" required></div>
                <div class="col-md-6"><label class="form-label">{{ $user ? 'كلمة مرور جديدة (اتركها فارغة للإبقاء)' : 'كلمة المرور *' }}</label><input name="password" type="password" class="form-control" @required(!$user)></div>
                <div class="col-md-6">
                    <label class="form-label">الدور *</label>
                    <select name="role_id" class="form-select" required>
                        @foreach($roles as $role)
                        <option value="{{ $role->id }}" @selected(old('role_id', $user?->role_id) == $role->id)>{{ $role->label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary">حفظ</button>
                    <a href="{{ route('users.index') }}" class="btn btn-link">إلغاء</a>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
