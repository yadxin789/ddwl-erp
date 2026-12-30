@extends('layouts.admin')

@section('title', 'BOM 报价阶梯')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="font-monospace">{{ $bom->bom_code }}</span>
            <span class="badge bg-light text-dark border ms-1">{{ $bom->version }}</span>
            <span class="ms-2 text-muted small">{{ $bom->product->material_code ?? '' }} {{ $bom->product->name ?? '' }}</span>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('bom.snapshots', $bom) }}" class="btn btn-sm btn-outline-secondary">查看快照</a>
            <a href="{{ route('bom.show', $bom) }}" class="btn btn-sm btn-outline-secondary">返回 BOM</a>
        </div>
    </div>
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small">单套工时（分钟）</label>
                <input name="labor_minutes" type="number" step="0.1" min="0" value="{{ $quote['options']['labor_minutes'] }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small">工时单价（元/时）</label>
                <input name="labor_rate" type="number" step="0.01" min="0" value="{{ $quote['options']['labor_rate'] }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small">制造费用率</label>
                <input name="overhead_rate" type="number" step="0.01" min="0" max="1" value="{{ $quote['options']['overhead_rate'] }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small">损耗率</label>
                <input name="scrap_rate" type="number" step="0.01" min="0" max="1" value="{{ $quote['options']['scrap_rate'] }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small">目标毛利率</label>
                <input name="margin" type="number" step="0.01" min="0" max="0.95" value="{{ $quote['options']['margin'] }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <button class="btn btn-sm btn-primary w-100">重新测算</button>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-3">
    @foreach ([
        ['材料成本', $quote['material'], 'text-body'],
        ['工时成本', $quote['labor'], 'text-body'],
        ['制造费用', $quote['overhead'], 'text-body'],
        ['损耗', $quote['scrap'], 'text-body'],
        ['单套总成本', $quote['cost'], 'text-primary'],
        ['建议报价（未税）', $quote['price'], 'text-success'],
        ['含税报价', $quote['price_with_tax'], 'text-success'],
        ['单套毛利', $quote['profit'], 'text-success'],
    ] as [$label, $value, $class])
        <div class="col-6 col-md-3">
            <div class="card h-100"><div class="card-body">
                <div class="text-muted small">{{ $label }}</div>
                <div class="fs-5 {{ $class }}">{{ number_format((float) $value, 2) }}</div>
            </div></div>
        </div>
    @endforeach
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>已维护阶梯价（{{ $tiers->count() }}）</span>
                <form method="POST" action="{{ route('bom.price-tiers.auto', $bom) }}">
                    @csrf
                    @foreach (['labor_minutes', 'labor_rate', 'overhead_rate', 'scrap_rate', 'margin'] as $field)
                        <input type="hidden" name="{{ $field }}" value="{{ $quote['options'][$field] }}">
                    @endforeach
                    <button class="btn btn-sm btn-outline-primary">按成本一键生成 4 档建议价</button>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                    <tr><th>类型</th><th>客户</th><th>数量区间</th><th class="text-end">单价</th><th>有效期</th><th></th></tr>
                    </thead>
                    <tbody>
                    @forelse ($tiers as $tier)
                        <tr>
                            <td>{{ $tier->tier_type === 'customer' ? '客户价' : '数量价' }}</td>
                            <td>{{ $tier->customer_name ?: '-' }}</td>
                            <td>{{ $tier->rangeLabel() }}</td>
                            <td class="text-end fw-semibold">{{ number_format($tier->unit_price, 2) }} {{ $tier->currency }}</td>
                            <td class="small text-muted">
                                {{ $tier->valid_from?->format('Y-m-d') ?? '不限' }} ~ {{ $tier->valid_to?->format('Y-m-d') ?? '不限' }}
                            </td>
                            <td class="text-end">
                                <form method="POST" action="{{ route('bom.price-tiers.destroy', [$bom, $tier]) }}">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger py-0">删除</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-3">尚未维护阶梯价</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header">新增阶梯价</div>
            <div class="card-body">
                <form method="POST" action="{{ route('bom.price-tiers.store', $bom) }}" class="row g-2">
                    @csrf
                    <div class="col-6">
                        <label class="form-label small">类型</label>
                        <select name="tier_type" class="form-select form-select-sm">
                            <option value="qty">数量价</option>
                            <option value="customer">客户专属价</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small">客户（客户价必填）</label>
                        <input name="customer_name" class="form-control form-control-sm" maxlength="128">
                    </div>
                    <div class="col-6">
                        <label class="form-label small">起订量</label>
                        <input name="min_qty" type="number" step="0.001" min="0" value="1" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small">止量（留空=以上）</label>
                        <input name="max_qty" type="number" step="0.001" min="0" class="form-control form-control-sm">
                    </div>
                    <div class="col-6">
                        <label class="form-label small">单价</label>
                        <input name="unit_price" type="number" step="0.01" min="0" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small">有效期起</label>
                        <input name="valid_from" type="date" class="form-control form-control-sm">
                    </div>
                    <div class="col-6">
                        <label class="form-label small">有效期止</label>
                        <input name="valid_to" type="date" class="form-control form-control-sm">
                    </div>
                    <div class="col-6">
                        <label class="form-label small">备注</label>
                        <input name="remark" class="form-control form-control-sm" maxlength="255">
                    </div>
                    <div class="col-12">
                        <button class="btn btn-sm btn-primary w-100">保存阶梯价</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">按成本测算的建议阶梯（未保存）</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr><th>数量区间</th><th class="text-end">建议单价</th><th class="text-end">加成</th></tr></thead>
                    <tbody>
                    @foreach ($suggestions as $tier)
                        <tr>
                            <td>{{ $tier['min_qty'] }}{{ $tier['max_qty'] ? ' ~ '.$tier['max_qty'] : ' 以上' }}</td>
                            <td class="text-end">{{ number_format($tier['unit_price'], 2) }}</td>
                            <td class="text-end text-muted">×{{ $tier['markup'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
