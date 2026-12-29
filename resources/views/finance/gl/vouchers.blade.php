@extends('layouts.admin')

@section('title', '凭证中心')

@section('content')
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>记账凭证（{{ $year }} 年{{ $month ? ' '.$month.' 月' : '' }}，已过账金额 {{ number_format($postedAmount, 2) }}）</span>
        <div class="d-flex gap-2">
            <a class="btn btn-primary btn-sm" href="{{ route('finance.gl.vouchers.create') }}">新增凭证</a>
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('finance.gl.trial-balance', ['year' => $year, 'month' => $month ?? now()->month]) }}">试算平衡</a>
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('finance.gl.periods', ['year' => $year]) }}">期末结账</a>
        </div>
    </div>
    <div class="card-body">
        <form class="row g-2 mb-3" method="GET">
            <div class="col-md-2"><input type="number" name="year" value="{{ $year }}" class="form-control form-control-sm" placeholder="年度"></div>
            <div class="col-md-2">
                <select name="month" class="form-select form-select-sm">
                    <option value="">全年</option>
                    @for ($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected($month === $m)>{{ $m }} 月</option>
                    @endfor
                </select>
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">全部状态</option>
                    <option value="posted" @selected(request('status') === 'posted')>已过账</option>
                    <option value="draft" @selected(request('status') === 'draft')>草稿</option>
                    <option value="void" @selected(request('status') === 'void')>已作废</option>
                </select>
            </div>
            <div class="col-md-3">
                <select name="source_type" class="form-select form-select-sm">
                    <option value="">全部来源</option>
                    @foreach (\App\Models\Finance\GlVoucher::SOURCES as $k => $v)
                        <option value="{{ $k }}" @selected(request('source_type') === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">查询</button></div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr><th>凭证号</th><th>日期</th><th>摘要</th><th>来源</th><th class="text-end">借方</th><th class="text-end">贷方</th><th>状态</th><th class="text-end">分录</th></tr>
                </thead>
                <tbody>
                @forelse ($vouchers as $voucher)
                    <tr>
                        <td><a href="{{ route('finance.gl.vouchers.show', $voucher) }}" class="font-monospace">{{ $voucher->voucher_no }}</a></td>
                        <td>{{ $voucher->voucher_date?->format('Y-m-d') }}</td>
                        <td class="text-truncate" style="max-width:16rem">{{ $voucher->memo }}</td>
                        <td><span class="badge bg-light text-dark">{{ $voucher->sourceLabel() }}</span></td>
                        <td class="text-end">{{ number_format($voucher->total_debit, 2) }}</td>
                        <td class="text-end">{{ number_format($voucher->total_credit, 2) }}</td>
                        <td>
                            @if ($voucher->status === 'posted')
                                <span class="badge bg-success">已过账</span>
                            @elseif ($voucher->status === 'void')
                                <span class="badge bg-secondary">已作废</span>
                            @else
                                <span class="badge bg-warning text-dark">草稿</span>
                            @endif
                        </td>
                        <td class="text-end">{{ $voucher->lines_count }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">暂无凭证，可新增手工凭证或点击"期末结账"页的"同步业务单据"。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $vouchers->links() }}
    </div>
</div>
@endsection
