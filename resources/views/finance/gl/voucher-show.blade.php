@extends('layouts.admin')

@section('title', '凭证 '.$voucher->voucher_no)

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>凭证 {{ $voucher->voucher_no }}</span>
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('finance.gl.vouchers') }}">返回列表</a>
    </div>
    <div class="card-body">
        @if (session('success'))
            <div class="alert alert-success py-2">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
        @endif

        <div class="row g-3 mb-3 small">
            <div class="col-md-3"><span class="text-muted">日期：</span>{{ $voucher->voucher_date?->format('Y-m-d') }}</div>
            <div class="col-md-3"><span class="text-muted">期间：</span>{{ $voucher->period_year }}-{{ str_pad($voucher->period_month, 2, '0', STR_PAD_LEFT) }}</div>
            <div class="col-md-3"><span class="text-muted">来源：</span>{{ $voucher->sourceLabel() }}</div>
            <div class="col-md-3">
                <span class="text-muted">状态：</span>
                @if ($voucher->status === 'posted')
                    <span class="badge bg-success">已过账</span>
                @elseif ($voucher->status === 'void')
                    <span class="badge bg-secondary">已作废</span>
                @else
                    <span class="badge bg-warning text-dark">草稿</span>
                @endif
            </div>
            <div class="col-12"><span class="text-muted">摘要：</span>{{ $voucher->memo }}</div>
        </div>

        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead class="table-light">
                    <tr><th>#</th><th>科目</th><th>分录摘要</th><th class="text-end">借方</th><th class="text-end">贷方</th></tr>
                </thead>
                <tbody>
                @foreach ($voucher->lines as $line)
                    <tr>
                        <td>{{ $line->line_no }}</td>
                        <td><span class="font-monospace">{{ $line->account_code }}</span> {{ $line->account_name }}</td>
                        <td>{{ $line->memo }}</td>
                        <td class="text-end">{{ $line->debit > 0 ? number_format($line->debit, 2) : '' }}</td>
                        <td class="text-end">{{ $line->credit > 0 ? number_format($line->credit, 2) : '' }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr class="table-light">
                        <th colspan="3" class="text-end">合计</th>
                        <th class="text-end">{{ number_format($voucher->total_debit, 2) }}</th>
                        <th class="text-end">{{ number_format($voucher->total_credit, 2) }}</th>
                    </tr>
                </tfoot>
            </table>
        </div>

        @if ($voucher->status === 'draft')
            <form method="POST" action="{{ route('finance.gl.vouchers.post', $voucher) }}">
                @csrf
                <button class="btn btn-primary btn-sm">过账</button>
            </form>
        @endif
    </div>
</div>
@endsection
