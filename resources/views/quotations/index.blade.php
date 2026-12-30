@extends('layouts.admin')

@section('title', '报价单')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>报价单（含审批流）</span>
        <div class="d-flex gap-2">
            @can('bom.quote.manage')
                <a href="{{ route('quotations.create') }}" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>新建报价单</a>
            @endcan
            @can('bom.view')
                <a href="{{ route('bom.index') }}" class="btn btn-sm btn-outline-secondary">BOM 列表</a>
            @endcan
        </div>
    </div>
    <div class="card-body">
        <div class="d-flex flex-wrap gap-2 mb-3">
            @php
                $total = array_sum($counts);
                $chips = ['draft' => '草稿', 'submitted' => '待审批', 'approved' => '已批准', 'rejected' => '已驳回', 'sent' => '已发送', 'accepted' => '已接受', 'void' => '已作废'];
            @endphp
            <a href="{{ route('quotations.index') }}" class="btn btn-sm {{ request('status') ? 'btn-outline-secondary' : 'btn-secondary' }}">全部 {{ $total }}</a>
            @foreach ($chips as $key => $label)
                <a href="{{ route('quotations.index', ['status' => $key]) }}"
                   class="btn btn-sm {{ request('status') === $key ? 'btn-secondary' : 'btn-outline-secondary' }}">
                    {{ $label }} {{ $counts[$key] ?? 0 }}
                </a>
            @endforeach
        </div>

        <form method="GET" class="row g-2 mb-3">
            <input type="hidden" name="status" value="{{ request('status') }}">
            <div class="col-md-4">
                <input name="keyword" value="{{ request('keyword') }}" class="form-control form-control-sm" placeholder="报价单号 / 客户名称">
            </div>
            <div class="col-auto"><button class="btn btn-sm btn-outline-primary">搜索</button></div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                <tr>
                    <th>报价单号</th><th>BOM</th><th>客户</th><th class="text-end">数量</th>
                    <th class="text-end">单价</th><th class="text-end">含税总额</th><th>状态</th>
                    <th>有效期至</th><th>创建</th><th class="text-end">操作</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($quotations as $quotation)
                    <tr>
                        <td class="font-monospace">{{ $quotation->quote_no }}</td>
                        <td>
                            @can('bom.view')
                                <a href="{{ route('bom.show', $quotation->bom_header_id) }}" class="text-decoration-none">
                                    {{ $quotation->bom->bom_code ?? '-' }}
                                </a>
                            @else
                                <span>{{ $quotation->bom->bom_code ?? '-' }}</span>
                            @endcan
                            <span class="badge bg-light text-dark border">{{ $quotation->bom->version ?? '' }}</span>
                        </td>
                        <td>{{ $quotation->customer_name ?: '-' }}</td>
                        <td class="text-end">{{ number_format($quotation->qty) }}</td>
                        <td class="text-end">{{ number_format($quotation->unit_price, 4) }}</td>
                        <td class="text-end">{{ number_format($quotation->total_amount, 2) }}</td>
                        <td>
                            <span class="badge {{ $quotation->statusBadge() }}">{{ $quotation->statusLabel() }}</span>
                        </td>
                        <td class="small text-muted">{{ $quotation->valid_until?->format('Y-m-d') ?? '-' }}</td>
                        <td class="small text-muted">{{ $quotation->created_at?->format('m-d H:i') }}</td>
                        <td class="text-end">
                            <a href="{{ route('quotations.show', $quotation) }}" class="btn btn-sm btn-outline-primary">详情</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">暂无报价单，点击右上角「新建报价单」</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if ($quotations->hasPages())
        <div class="card-footer">{{ $quotations->links() }}</div>
    @endif
</div>
@endsection
