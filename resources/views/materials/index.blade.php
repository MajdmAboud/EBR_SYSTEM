@extends('layouts.app')

@section('title', 'المواد الخام')
@section('nav-materials', 'active')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4">المواد الخام</h1>
    @if(auth()->user()->hasPermission('materials.manage'))
    <a href="{{ route('materials.create') }}" class="btn btn-primary">مادة جديدة</a>
    @endif
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th>الكود</th>
                    <th>الاسم</th>
                    <th>المورد</th>
                    <th>رقم الدفعة</th>
                    <th>الكمية</th>
                    <th>الوحدة</th>
                    <th>انتهاء الصلاحية</th>
                    @if(auth()->user()->hasPermission('materials.manage'))<th></th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse($materials as $material)
                <tr>
                    <td>{{ $material->code }}</td>
                    <td>{{ $material->name }}</td>
                    <td>{{ $material->supplier }}</td>
                    <td>{{ $material->lot_number }}</td>
                    <td>{{ $material->quantity }}</td>
                    <td>{{ $material->unit }}</td>
                    <td>{{ $material->expiry_date?->format('Y-m-d') }}</td>
                    @if(auth()->user()->hasPermission('materials.manage'))
                    <td class="text-end">
                        <a href="{{ route('materials.edit', $material) }}" class="btn btn-sm btn-outline-primary">تعديل</a>
                        <form method="POST" action="{{ route('materials.destroy', $material) }}" class="d-inline" onsubmit="return confirm('حذف المادة؟')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">حذف</button>
                        </form>
                    </td>
                    @endif
                </tr>
                @empty
                <tr><td colspan="8" class="text-center text-muted">لا توجد مواد</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($materials->hasPages())<div class="card-footer">{{ $materials->links() }}</div>@endif
</div>
@endsection
