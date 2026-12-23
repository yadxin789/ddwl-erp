@extends('layouts.admin')

@section('title', '缺料清单详情')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>
            缺料清单 <span class="font-monospace">{{ $shortage->shortage_no }}</span>
            @if ($shortage->status === 'open')
                <span class="badge bg-danger ms-1">未结</span>
            @else
                <span class="badge bg-secondary ms-1">已结</span>
            @endif
        </span>
        <a href="{{ route('production.shortages') }}" class="btn btn-sm btn-outline-secondary">返回清单</a>
    </div>
    <div class="card-body py-3">
        <div class="row small">
            <div class="col-md-3"><span class="text-muted">生产工单：</span><span class="font-monospace">{{ $shortage->source_no }}</span></div>
            <div class="col-md-3"><span class="text-muted">产品：</span>{{ $shortage->product->material_code ?? '-' }} {{ $shortage->product->name ?? '' }}</div>
            <div class="col-md-2"><span class="text-muted">计划数量：</span>{{ rtrim(rtrim(number_format((float) $shortage->plan_qty, 4, '.', ''), '0'), '.') }}</div>
            <div class="col-md-2"><span class="text-muted">缺料项：</span><span class="text-danger fw-semibold">{{ $shortage->shortage_items }}</span> / {{ $shortage->total_items }}</div>
            <div class="col-md-2"><span class="text-muted">通知时间：</span>{{ $shortage->notified_at?->format('m-d H:i') ?? '-' }}</div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>类型</th><th>物料编码</th><th>名称</th>
                        <th class="text-end">单台用量</th><th class="text-end">需求数量</th>
                        <th class="text-end">可用库存</th><th class="text-end">缺口</th>
                        <th>建议</th><th>备注</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($shortage->lines as $line)
                        <tr>
                            <td class="small">{{ \App\Support\MaterialTypeRegistry::label($line->material_type ?? 'assembly') }}</td>
                            <td class="font-monospace small">{{ $line->material->material_code ?? '-' }}</td>
                            <td class="small">{{ $line->material->name ?? '-' }}</td>
                            <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->qty_per, 4, '.', ''), '0'), '.') }}</td>
                            <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->required_qty, 4, '.', ''), '0'), '.') }}</td>
                            <td class="text-end text-muted">{{ rtrim(rtrim(number_format((float) $line->available_qty, 4, '.', ''), '0'), '.') }}</td>
                            <td class="text-end text-danger fw-semibold">{{ rtrim(rtrim(number_format((float) $line->shortage_qty, 4, '.', ''), '0'), '.') }}</td>
                            <td>
                                @if ($line->handling === 'purchase')
                                    <span class="badge bg-primary-subtle text-primary border border-primary">采购</span>
                                @elseif ($line->handling === 'produce')
                                    <span class="badge bg-warning-subtle text-warning border border-warning">自制</span>
                                @else
                                    <span class="badge bg-light text-muted">待定</span>
                                @endif
                            </td>
                            <td class="small text-muted">{{ $line->remark ?? '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="alert alert-warning py-2 small mb-0">
            <i class="fa-solid fa-bell me-1"></i>
            缺料清单生成时已向采购、仓库、生产岗位推送站内消息与待办；采购可直接据此开采购申请，仓库负责核对库存与补建库存卡。
        </div>
    </div>
</div>
@endsection
