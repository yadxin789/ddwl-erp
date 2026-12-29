@extends('layouts.admin')

@section('title', '考勤管理')

@section('content')
@if (session('success'))
    <div class="alert alert-success py-2">{{ session('success') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
@endif

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">补录 / 登记考勤</div>
            <div class="card-body">
                <form method="POST" action="{{ route('hr.attendances.store') }}">
                    @csrf
                    <div class="mb-2">
                        <label class="form-label small">员工</label>
                        <select name="employee_id" class="form-select form-select-sm" required>
                            @foreach ($employees as $employee)
                                <option value="{{ $employee->id }}">{{ $employee->emp_no }} {{ $employee->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2"><label class="form-label small">日期</label><input type="date" name="work_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                    <div class="row g-2 mb-2">
                        <div class="col-6"><label class="form-label small">上班</label><input type="time" name="check_in" class="form-control form-control-sm"></div>
                        <div class="col-6"><label class="form-label small">下班</label><input type="time" name="check_out" class="form-control form-control-sm"></div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">请假类型（填了视为请假）</label>
                        <input name="leave_type" class="form-control form-control-sm" placeholder="如：年假 / 病假">
                    </div>
                    <button class="btn btn-primary btn-sm w-100">保存考勤</button>
                </form>
                <div class="small text-muted mt-2">09:00 后上班=迟到，18:00 前下班=早退，无上班卡=缺勤。</div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>考勤记录（{{ $month }}，共 {{ $records->total() }} 条）</span>
                <form class="d-flex gap-2" method="GET">
                    <input type="month" name="month" value="{{ $month }}" class="form-control form-control-sm">
                    <button class="btn btn-outline-secondary btn-sm">查看</button>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>日期</th><th>员工</th><th>部门</th><th>上班</th><th>下班</th><th>状态</th></tr>
                        </thead>
                        <tbody>
                        @forelse ($records as $record)
                            <tr>
                                <td>{{ $record->work_date?->format('Y-m-d') }}</td>
                                <td>{{ $record->employee?->name }}</td>
                                <td>{{ $record->employee?->department?->name }}</td>
                                <td>{{ $record->check_in?->format('H:i') ?? '—' }}</td>
                                <td>{{ $record->check_out?->format('H:i') ?? '—' }}</td>
                                <td>
                                    @php
                                        $badge = ['normal' => 'success', 'late' => 'warning', 'early' => 'warning', 'absent' => 'danger', 'leave' => 'secondary'][$record->status] ?? 'light';
                                        $label = ['normal' => '正常', 'late' => '迟到', 'early' => '早退', 'absent' => '缺勤', 'leave' => '请假'][$record->status] ?? $record->status;
                                    @endphp
                                    <span class="badge bg-{{ $badge }}">{{ $label }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">本月还没有考勤记录，可在左侧补录。</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        {{ $records->links() }}
    </div>
</div>
@endsection
