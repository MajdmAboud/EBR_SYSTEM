@extends('layouts.app')

@section('title', 'الأدوار والصلاحيات')
@section('nav-users', 'active')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4">الأدوار والصلاحيات</h1>
    <a href="{{ route('users.index') }}" class="btn btn-link">رجوع للمستخدمين</a>
</div>
<div class="row g-3">
    @foreach($roles as $role)
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>{{ $role->label }}</strong>
                <span class="badge bg-secondary">{{ $role->permissions->count() }} صلاحية</span>
            </div>
            <form method="POST" action="{{ route('roles.permissions.update', $role) }}">
                @csrf
                <div class="card-body">
                    <div class="row g-2">
                        @foreach(\App\Models\Permission::orderBy('group')->get() as $permission)
                        <div class="col-md-6">
                            <div class="form-check">
                                <input type="checkbox" name="permissions[]" value="{{ $permission->name }}" class="form-check-input" id="perm-{{ $role->id }}-{{ $permission->id }}" @checked($role->permissions->contains('id', $permission->id))>
                                <label for="perm-{{ $role->id }}-{{ $permission->id }}" class="form-check-label small">{{ $permission->label }}</label>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
                <div class="card-footer"><button class="btn btn-sm btn-primary">حفظ صلاحيات الدور</button></div>
            </form>
        </div>
    </div>
    @endforeach
</div>
@endsection
