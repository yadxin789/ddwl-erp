@extends('layouts.admin')

@section('title', '期末结账')

@section('content')
@if (session('success'))
    <div class="alert alert-success py-2">{{ session('success') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
@endif

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>{{ $year }} 年会计期间</span>
                <form class="d-flex gap-2" method="GET">
                    <input type="number" name="year" value="{{ $year }}" class="form-control form-control-sm" style="width:6rem">
                    <button class="btn btn-outline-secondary btn-sm">切换年度</button>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>期间</th><th>状态</th><th>结账时间</th><th class="text-end">操作</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($periods as $period)
                            <tr>
                                <td class="font-monospace">{{ $period->label() }}</td>
                                <td>
                                    @if ($period->isClosed())
                                        <span class="badge bg-secondary">已结账</span>
                                    @else
                                        <span class="badge bg-success">开放</span>
                                    @endif
                                </td>
                                <td class="small text-muted">{{ $period->closed_at?->format('Y-m-d H:i') ?? '—' }}</td>
                                <td class="text-end">
                                    @if ($period->isClosed())
                                        <form method="POST" action="{{ route('finance.gl.periods.reopen') }}" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="year" value="{{ $year }}">
                                            <input type="hidden" name="month" value="{{ $period->month }}">
                                            <button class="btn btn-outline-secondary btn-sm">反结账</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('finance.gl.periods.close') }}" class="d-inline"
                                              onsubmit="return confirm('结账后本期不能再记账，确认结转 {{ $period->label() }} 损益？')">
                                            @csrf
                                            <input type="hidden" name="year" value="{{ $year }}">
                                            <input type="hidden" name="month" value="{{ $period->month }}">
                                            <button class="btn btn-primary btn-sm">结账</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">年度结转</div>
            <div class="card-body small">
                <p class="mb-2">12 月结账后，把"本年利润"余额转入"利润分配—未分配利润"，并自动开好下一年度 12 个期间。</p>
                @if ($yearEndVoucher)
                    <div class="alert alert-success py-2 mb-2">
                        已完成年结：<span class="font-monospace">{{ $yearEndVoucher->voucher_no }}</span>
                    </div>
                @endif
                <form method="POST" action="{{ route('finance.gl.year-end') }}"
                      onsubmit="return confirm('确认进行 {{ $year }} 年度结转？')">
                    @csrf
                    <input type="hidden" name="year" value="{{ $year }}">
                    <button class="btn btn-warning btn-sm w-100">执行 {{ $year }} 年度结转</button>
                </form>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">业务单据同步</div>
            <div class="card-body small">
                <p class="mb-2">把销售发票、采购账单、收付款、库存调整补记成总账凭证（按单据幂等，不会重复记账）。</p>
                <form method="POST" action="{{ route('finance.gl.sync') }}">
                    @csrf
                    <button class="btn btn-outline-primary btn-sm w-100">同步业务单据到总账</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
