@extends('layouts.admin')

@section('title', '快照对比')

@section('content')
@php
    $summary = $diff['summary'];
    $deltaClass = $summary['delta'] > 0 ? 'text-danger' : ($summary['delta'] < 0 ? 'text-success' : 'text-muted');
@endphp

<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="font-monospace">{{ $bom->bom_code }}</span>
            <span class="badge bg-light text-dark border ms-1">{{ $bom->version }}</span>
            <span class="ms-2 small text-muted">
                基准：{{ $from->label }}（{{ $from->created_at?->format('Y-m-d H:i') }}） →
                对照：{{ $to ? $to->label : '当前 BOM' }}
            </span>
        </div>
        <a href="{{ route('bom.snapshots', $bom) }}" class="btn btn-sm btn-outline-secondary">返回快照列表</a>
    </div>
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small">对比到</label>
                <select name="to" class="form-select form-select-sm">
                    <option value="">当前 BOM（实时明细）</option>
                    @foreach ($snapshots as $item)
                        <option value="{{ $item->id }}" @selected($to && $to->id === $item->id)>
                            #{{ $item->id }} {{ $item->label }}（{{ $item->created_at?->format('m-d H:i') }}）
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-sm btn-primary w-100">重新对比</button>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small">新增行</div>
            <div class="fs-4 text-success">{{ $summary['added'] }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small">删除行</div>
            <div class="fs-4 text-danger">{{ $summary['removed'] }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small">用量/单价变化</div>
            <div class="fs-4 text-warning">{{ $summary['changed'] }}</div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100"><div class="card-body">
            <div class="text-muted small">单套成本变化</div>
            <div class="fs-6 {{ $deltaClass }}">
                {{ number_format($summary['from_total'], 2) }} → {{ number_format($summary['to_total'], 2) }}
                （{{ $summary['delta'] >= 0 ? '+' : '' }}{{ number_format($summary['delta'], 2) }}）
            </div>
        </div></div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">新增行（{{ count($diff['added']) }}）</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead class="table-light"><tr><th>类型</th><th>物料编码</th><th>名称</th><th class="text-end">用量</th><th>单位</th><th class="text-end">单价</th><th class="text-end">金额</th></tr></thead>
            <tbody>
            @forelse ($diff['added'] as $row)
                <tr>
                    <td>{{ \App\Support\MaterialTypeRegistry::label($row['type']) }}</td>
                    <td class="font-monospace">{{ $row['material_code'] }}</td>
                    <td>{{ $row['material_name'] }}</td>
                    <td class="text-end">{{ rtrim(rtrim(number_format($row['qty'], 3, '.', ''), '0'), '.') }}</td>
                    <td>{{ $row['unit'] }}</td>
                    <td class="text-end">{{ number_format($row['unit_cost'], 4) }}</td>
                    <td class="text-end">{{ number_format($row['amount'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-3">无新增</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">删除行（{{ count($diff['removed']) }}）</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead class="table-light"><tr><th>类型</th><th>物料编码</th><th>名称</th><th class="text-end">原用量</th><th>单位</th><th class="text-end">原金额</th></tr></thead>
            <tbody>
            @forelse ($diff['removed'] as $row)
                <tr class="text-decoration-line-through text-muted">
                    <td>{{ \App\Support\MaterialTypeRegistry::label($row['type']) }}</td>
                    <td class="font-monospace">{{ $row['material_code'] }}</td>
                    <td>{{ $row['material_name'] }}</td>
                    <td class="text-end">{{ rtrim(rtrim(number_format($row['qty'], 3, '.', ''), '0'), '.') }}</td>
                    <td>{{ $row['unit'] }}</td>
                    <td class="text-end">{{ number_format($row['amount'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-3">无删除</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">用量 / 单价变化（{{ count($diff['changed']) }}）</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead class="table-light"><tr><th>物料编码</th><th>名称</th><th class="text-end">用量 原→新</th><th class="text-end">单价 原→新</th><th class="text-end">金额差</th></tr></thead>
            <tbody>
            @forelse ($diff['changed'] as $item)
                <tr>
                    <td class="font-monospace">{{ $item['row']['material_code'] }}</td>
                    <td>{{ $item['row']['material_name'] }}</td>
                    <td class="text-end">
                        {{ rtrim(rtrim(number_format($item['old']['qty'], 3, '.', ''), '0'), '.') }}
                        → {{ rtrim(rtrim(number_format($item['row']['qty'], 3, '.', ''), '0'), '.') }}
                        @if ($item['qty_diff'] != 0)
                            <span class="badge {{ $item['qty_diff'] > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success' }}">
                                {{ $item['qty_diff'] > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format($item['qty_diff'], 3, '.', ''), '0'), '.') }}
                            </span>
                        @endif
                    </td>
                    <td class="text-end">
                        {{ number_format($item['old']['unit_cost'], 4) }} → {{ number_format($item['row']['unit_cost'], 4) }}
                        @if ($item['price_diff'] != 0)
                            <span class="badge {{ $item['price_diff'] > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success' }}">
                                {{ $item['price_diff'] > 0 ? '+' : '' }}{{ number_format($item['price_diff'], 4) }}
                            </span>
                        @endif
                    </td>
                    <td class="text-end">{{ $item['amount_diff'] >= 0 ? '+' : '' }}{{ number_format($item['amount_diff'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-3">无变化</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
