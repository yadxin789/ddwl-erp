@extends('layouts.admin')

@section('title', '报价单 '.$quotation->quote_no)

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="font-monospace fw-semibold">{{ $quotation->quote_no }}</span>
            <span class="badge {{ $quotation->statusBadge() }} ms-1">{{ $quotation->statusLabel() }}</span>
            <span class="text-muted small ms-2">
                BOM {{ $quotation->bom->bom_code ?? '-' }} / {{ $quotation->bom->version ?? '' }}
            </span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('quotations.index') }}" class="btn btn-sm btn-outline-secondary">返回列表</a>
            @can('bom.quote.manage')
                @if (in_array($quotation->status, ['draft', 'rejected'], true))
                    <a href="{{ route('quotations.edit', $quotation) }}" class="btn btn-sm btn-outline-primary">编辑</a>
                    <form method="POST" action="{{ route('quotations.submit', $quotation) }}" class="d-inline">
                        @csrf
                        <button class="btn btn-sm btn-primary">提交审批</button>
                    </form>
                @endif
                @if ($quotation->status === 'approved')
                    <form method="POST" action="{{ route('quotations.send', $quotation) }}" class="d-inline">
                        @csrf
                        <button class="btn btn-sm btn-primary">发送客户</button>
                    </form>
                @endif
                @if ($quotation->status === 'sent')
                    <form method="POST" action="{{ route('quotations.accept', $quotation) }}" class="d-inline">
                        @csrf
                        <button class="btn btn-sm btn-success">登记客户接受</button>
                    </form>
                @endif
                @if (! in_array($quotation->status, ['void', 'accepted'], true))
                    <form method="POST" action="{{ route('quotations.void', $quotation) }}" class="d-inline"
                          onsubmit="return confirm('确认作废该报价单？')">
                        @csrf
                        <button class="btn btn-sm btn-outline-danger">作废</button>
                    </form>
                @endif
            @endcan
            @can('bom.quote.approve')
                @if ($quotation->status === 'submitted')
                    <form method="POST" action="{{ route('quotations.approve', $quotation) }}" class="d-inline">
                        @csrf
                        <button class="btn btn-sm btn-success">批准</button>
                    </form>
                    <form method="POST" action="{{ route('quotations.reject', $quotation) }}" class="d-inline d-flex gap-1">
                        @csrf
                        <input name="comment" class="form-control form-control-sm" style="width:160px" placeholder="驳回意见">
                        <button class="btn btn-sm btn-outline-danger">驳回</button>
                    </form>
                @endif
            @endcan
        </div>
    </div>
    @if ($errors->any())
        <div class="card-body pb-0">
            <div class="alert alert-danger small mb-0">{{ $errors->first() }}</div>
        </div>
    @endif
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-7">
                <table class="table table-sm mb-0">
                    <tbody>
                    <tr><th class="text-muted" style="width:130px">客户</th><td>{{ $quotation->customer_name ?: '-' }}</td></tr>
                    <tr><th class="text-muted">数量</th><td>{{ number_format($quotation->qty) }}</td></tr>
                    <tr><th class="text-muted">未税单价</th><td>{{ number_format($quotation->unit_price, 4) }} {{ $quotation->currency }}</td></tr>
                    <tr><th class="text-muted">税率</th><td>{{ number_format($quotation->tax_rate * 100, 2) }}%</td></tr>
                    <tr><th class="text-muted">未税金额</th><td>{{ number_format($quotation->amountBeforeTax(), 2) }}</td></tr>
                    <tr><th class="text-muted">税额</th><td>{{ number_format($quotation->taxAmount(), 2) }}</td></tr>
                    <tr class="fw-semibold"><th class="text-muted">含税总额</th><td>{{ number_format($quotation->total_amount, 2) }}</td></tr>
                    <tr><th class="text-muted">有效期至</th><td>{{ $quotation->valid_until?->format('Y-m-d') ?? '-' }}</td></tr>
                    <tr><th class="text-muted">备注</th><td class="small">{{ $quotation->note ?: '-' }}</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="col-md-5">
                <div class="border rounded p-3 h-100 bg-light-subtle">
                    <div class="text-muted small mb-1">基于当前 BOM 成本测算</div>
                    <div class="d-flex justify-content-between"><span>单套成本</span><strong>{{ number_format($unitCost, 2) }}</strong></div>
                    <div class="d-flex justify-content-between"><span>报价毛利</span>
                        <strong class="{{ ($margin ?? 0) >= 0 ? 'text-success' : 'text-danger' }}">
                            {{ $margin === null ? '-' : number_format($margin * 100, 2).'%' }}
                        </strong>
                    </div>
                    <div class="d-flex justify-content-between"><span>毛利额（未税）</span>
                        <strong>{{ $margin === null ? '-' : number_format($quotation->amountBeforeTax() - $unitCost * $quotation->qty, 2) }}</strong>
                    </div>
                    <hr class="my-2">
                    <div class="small text-muted">创建：{{ $quotation->creator->name ?? '-' }} · {{ $quotation->created_at?->format('Y-m-d H:i') }}</div>
                    <div class="small text-muted">批准：{{ $quotation->approver->name ?? '-' }} · {{ $quotation->approved_at?->format('Y-m-d H:i') ?? '待审批' }}</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">审批与操作时间线</div>
    <div class="card-body">
        <ul class="list-unstyled mb-0">
            @forelse ($quotation->events as $event)
                <li class="d-flex gap-3 py-2 border-bottom">
                    <div class="text-muted small" style="width:130px">{{ $event->created_at?->format('Y-m-d H:i') }}</div>
                    <div class="flex-grow-1">
                        <span class="badge bg-light text-dark border">{{ $event->actionLabel() }}</span>
                        <span class="ms-2 small">{{ $event->comment ?: '' }}</span>
                    </div>
                    <div class="text-muted small">{{ $event->actor->name ?? '系统' }}</div>
                </li>
            @empty
                <li class="text-muted small">暂无记录</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
