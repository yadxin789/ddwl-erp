@php($qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'))
<div>
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <span class="font-monospace">{{ $bom->bom_code }}</span>
                <span class="badge bg-light text-dark border ms-1">{{ $bom->version }}</span>
                <span class="ms-2 text-muted small">{{ $bom->product->material_code ?? '' }} {{ $bom->product->name ?? '' }}</span>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('bom.show', $bom) }}" class="btn btn-sm btn-outline-secondary">返回 BOM</a>
                <a href="{{ route('bom.snapshots', $bom) }}" class="btn btn-sm btn-outline-secondary">快照对比</a>
            </div>
        </div>
        <div class="card-body py-2">
            @if ($flash)<div class="alert alert-success py-1 px-2 small mb-2">{{ $flash }}</div>@endif
            @if ($error)<div class="alert alert-danger py-1 px-2 small mb-2">{{ $error }}</div>@endif
            <div class="row g-2">
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">单套工时（分）</label>
                    <input wire:model.blur="laborMinutes" type="number" step="0.1" min="0" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1">工时单价（元/时）</label>
                    <input wire:model.blur="laborRate" type="number" step="0.01" min="0" class="form-control form-control-sm">
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label small mb-1">制造费用率</label>
                    <input wire:model.blur="overheadRate" type="number" step="0.01" min="0" max="1" class="form-control form-control-sm">
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label small mb-1">损耗率</label>
                    <input wire:model.blur="scrapRate" type="number" step="0.01" min="0" max="1" class="form-control form-control-sm">
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label small mb-1">目标毛利率</label>
                    <input wire:model.blur="margin" type="number" step="0.01" min="0" max="0.95" class="form-control form-control-sm">
                </div>
                <div class="col-12 col-md-2 d-flex align-items-end">
                    <span class="text-muted small" wire:loading>重算中…</span>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-2 mb-3">
        @foreach ([
            ['材料成本', $quote['material'], 'text-body'],
            ['工时', $quote['labor'], 'text-body'],
            ['制造费用', $quote['overhead'], 'text-body'],
            ['损耗', $quote['scrap'], 'text-body'],
            ['单套成本', $quote['cost'], 'text-primary'],
            ['建议报价（未税）', $quote['price'], 'text-success'],
            ['含税报价', $quote['price_with_tax'], 'text-success'],
            ['单套毛利', $quote['profit'], 'text-success'],
        ] as [$label, $value, $class])
            <div class="col-6 col-md-3">
                <div class="border rounded p-2 bg-white h-100">
                    <div class="text-muted small">{{ $label }}</div>
                    <div class="fs-6 {{ $class }}">{{ number_format((float) $value, 2) }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>阶梯价（{{ count($tiers) }}）· 单元格改完即存</span>
                    <button wire:click="autoGenerate" class="btn btn-sm btn-outline-primary">一键生成 4 档建议价</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                        <tr><th>类型</th><th>客户</th><th class="text-end">起订量</th><th class="text-end">止量</th><th class="text-end">单价</th><th></th></tr>
                        </thead>
                        <tbody>
                        @forelse ($tiers as $index => $tier)
                            <tr wire:key="tier-{{ $tier['id'] }}">
                                <td class="small">{{ $tier['tier_type'] === 'customer' ? '客户价' : '数量价' }}</td>
                                <td>
                                    <input value="{{ $tier['customer_name'] }}" class="form-control form-control-sm"
                                           wire:change="updateTier({{ $index }}, 'customer_name', $event.target.value)">
                                </td>
                                <td class="text-end">
                                    <input type="number" step="0.001" value="{{ $qty($tier['min_qty']) }}" class="form-control form-control-sm text-end"
                                           wire:change="updateTier({{ $index }}, 'min_qty', $event.target.value)">
                                </td>
                                <td class="text-end">
                                    <input type="number" step="0.001" value="{{ $tier['max_qty'] === null ? '' : $qty($tier['max_qty']) }}"
                                           class="form-control form-control-sm text-end" placeholder="以上"
                                           wire:change="updateTier({{ $index }}, 'max_qty', $event.target.value)">
                                </td>
                                <td class="text-end">
                                    <input type="number" step="0.01" value="{{ number_format($tier['unit_price'], 2, '.', '') }}"
                                           class="form-control form-control-sm text-end fw-semibold"
                                           wire:change="updateTier({{ $index }}, 'unit_price', $event.target.value)">
                                </td>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-danger py-0" wire:click="removeTier({{ $index }})"
                                            wire:confirm="删除该阶梯价？">删</button>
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
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small mb-1">类型</label>
                            <select wire:model="newTier.tier_type" class="form-select form-select-sm">
                                <option value="qty">数量价</option>
                                <option value="customer">客户专属价</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">客户</label>
                            <input wire:model="newTier.customer_name" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">起订量</label>
                            <input wire:model="newTier.min_qty" type="number" step="0.001" class="form-control form-control-sm">
                            @error('newTier.min_qty')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">止量（空=以上）</label>
                            <input wire:model="newTier.max_qty" type="number" step="0.001" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">单价</label>
                            <input wire:model="newTier.unit_price" type="number" step="0.01" class="form-control form-control-sm">
                            @error('newTier.unit_price')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">备注</label>
                            <input wire:model="newTier.remark" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">有效期起</label>
                            <input wire:model="newTier.valid_from" type="date" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">有效期止</label>
                            <input wire:model="newTier.valid_to" type="date" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <button wire:click="addTier" class="btn btn-sm btn-primary w-100">保存阶梯价</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">建议阶梯（按成本）</div>
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr><th>数量区间</th><th class="text-end">建议单价</th><th class="text-end">加成</th></tr></thead>
                    <tbody>
                    @foreach ($suggestions as $row)
                        <tr>
                            <td class="small">{{ $row['min_qty'] }}{{ $row['max_qty'] ? ' ~ '.$row['max_qty'] : ' 以上' }}</td>
                            <td class="text-end">{{ number_format($row['unit_price'], 2) }}</td>
                            <td class="text-end text-muted small">×{{ $row['markup'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
