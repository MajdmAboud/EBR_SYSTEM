@extends('layouts.app')

@section('title', 'المعدات')
@section('nav-equipment', 'active')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4">المعدات</h1>
    @if(auth()->user()->hasPermission('equipment.manage'))
    <a href="{{ route('equipment.create') }}" class="btn btn-primary">معدة جديدة</a>
    @endif
</div>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th>الكود</th>
                    <th>الاسم</th>
                    <th>النوع</th>
                    <th>الموقع</th>
                    <th>تاريخ المعايرة</th>
                    <th>استحقاق المعايرة</th>
                    @if(auth()->user()->hasPermission('equipment.manage'))<th></th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse($equipment as $item)
                <tr>
                    <td>{{ $item->code }}</td>
                    <td>{{ $item->name }}</td>
                    <td>{{ $item->type }}</td>
                    <td>{{ $item->location }}</td>
                    <td>{{ $item->calibration_date?->format('Y-m-d') }}</td>
                    <td>
                        {{ $item->calibration_due_date?->format('Y-m-d') }}
                        @if($item->calibration_due_date && $item->calibration_due_date->isPast())
                        <span class="badge bg-danger">منتهية</span>
                        @endif
                    </td>
                    @if(auth()->user()->hasPermission('equipment.manage'))
                    <td class="text-end">
                        <a href="{{ route('equipment.edit', $item) }}" class="btn btn-sm btn-outline-primary">تعديل</a>
                        <form method="POST" action="{{ route('equipment.destroy', $item) }}" class="d-inline" onsubmit="return confirm('حذف المعدة؟')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger">حذف</button>
                        </form>
                    </td>
                    @endif
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-muted">لا توجد معدات</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($equipment->hasPages())<div class="card-footer">{{ $equipment->links() }}</div>@endif
</div>
@endsection
