@extends('layouts.admin')

@section('title', '试算平衡表')

@section('content')
<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>试算平衡表 {{ $year }}-{{ str_pad($month, 2, '0', STR_PAD_LEFT) }}</span>
        <div class="d-flex gap-2">
            <form class="d-flex gap-2" method="GET">
                <input type="number" name="year" value="{{ $year }}" class="form-control form-control-sm" style="width:6rem">
                <select name="month" class="form-select form-select-sm" style="width:6rem">
                    @for ($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected($month === $m)>{{ $m }} 月</option>
                    @endfor
                </select>
                <button class="btn btn-outline-secondary btn-sm">查看</button>
            </form>
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('finance.gl.vouchers') }}">凭证中心</a>
        </div>
    </div>
    <div class="card-body">
        <div class="mb-2 small">
            期间状态：
            @if ($period && $period->isClosed())
                <span class="badge bg-secondary">已结账</span>
            @else
                <span class="badge bg-success">开放</span>
            @endif
            @if ($report['balanced'])
                <span class="badge bg-success ms-2">借贷平衡</span>
            @else
                <span class="badge bg-danger ms-2">借贷不平衡</span>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle">
                <thead class="table-light">
                    <tr><th>科目</th><th>名称</th><th>类别</th><th>方向</th><th class="text-end">期初余额</th><th class="text-end">本期借方</th><th class="text-end">本期贷方</th><th class="text-end">期末余额</th></tr>
                </thead>
                <tbody>
                @forelse ($report['rows'] as $row)
                    <tr>
                        <td class="font-monospace">{{ $row['code'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td>{{ $row['category'] }}</td>
                        <td>{{ $row['direction'] }}</td>
                        <td class="text-end">{{ number_format($row['opening'], 2) }}</td>
                        <td class="text-end">{{ number_format($row['debit'], 2) }}</td>
                        <td class="text-end">{{ number_format($row['credit'], 2) }}</td>
                        <td class="text-end fw-semibold">{{ number_format($row['closing'], 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">本期还没有已过账凭证。</td></tr>
                @endforelse
                </tbody>
                <tfoot>
                    <tr class="table-light fw-semibold">
                        <td colspan="4" class="text-end">合计</td>
                        <td class="text-end">—</td>
                        <td class="text-end">{{ number_format($report['debit'], 2) }}</td>
                        <td class="text-end">{{ number_format($report['credit'], 2) }}</td>
                        <td class="text-end">—</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
