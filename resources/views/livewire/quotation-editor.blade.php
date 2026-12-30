@php($money = fn ($v) => number_format((float) $v, 2))
<div>
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>
                <i class="fa-solid fa-file-invoice-dollar me-2"></i>{{ $quotationId ? '编辑报价单' : '新建报价单' }}
                @if ($quotationId)
                    <span class="badge bg-light text-dark border ms-1">#{{ $quotationId }}</span>
                @endif
            </span>
            <a href="{{ route('quotations.index') }}" class="btn btn-sm btn-outline-secondary">返回报价单列表</a>
        </div>
        <div class="card-body py-2">
            @if ($flash)<div class="alert alert-success py-1 px-2 small mb-2">{{ $flash }}</div>@endif
            @if ($error)<div class="alert alert-danger py-1 px-2 small mb-2">{{ $error }}</div>@endif
            <div class="text-muted small">选 BOM 与数量后自动命中阶梯价；改数量会实时重算成本、毛利与含税总额。</div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">报价要素</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label small mb-1">BOM</label>
                            <select wire:model.live="bomId" class="form-select form-select-sm" @disabled($quotationId)>
                                @foreach ($boms as $item)
                                    <option value="{{ $item->id }}">{{ $item->bom_code }} · {{ $item->product->name ?? '' }}（{{ $item->version }}）</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small mb-1">客户</label>
                            <input wire:model.blur="customerName" class="form-control form-control-sm" placeholder="客户名称（客户价匹配用）">
                        </div>
                        <div class="col-4 col-md-3">
                            <label class="form-label small mb-1">数量</label>
                            <input wire:model.blur="qty" type="number" step="0.001" min="0.001" class="form-control form-control-sm">
                            @error('qty')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-4 col-md-3">
                            <label class="form-label small mb-1">单价（未税）</label>
                            <input wire:model.blur="unitPrice" type="number" step="0.01" min="0" class="form-control form-control-sm">
                            @error('unitPrice')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-4 col-md-2">
                            <label class="form-label small mb-1">税率</label>
                            <input wire:model.blur="taxRate" type="number" step="0.01" min="0" max="1" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small mb-1">有效期至</label>
                            <input wire:model.blur="validUntil" type="date" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <label class="form-label small mb-1">备注</label>
                            <input wire:model.blur="note" class="form-control form-control-sm" placeholder="付款条件 / 交期 / 特殊要求">
                        </div>
                        <div class="col-12 d-flex gap-2">
                            <button wire:click="saveDraft" class="btn btn-sm btn-outline-primary">保存草稿</button>
                            <button wire:click="submitForApproval" class="btn btn-sm btn-primary">保存并提交审批</button>
                            <button wire:click="applyTierPrice" class="btn btn-sm btn-outline-secondary">按阶梯价填充单价</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header">实时测算</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between py-1 border-bottom"><span class="text-muted small">单套成本</span><strong>{{ $money($cost) }}</strong></div>
                    <div class="d-flex justify-content-between py-1 border-bottom"><span class="text-muted small">成本合计（×{{ rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.') }}）</span><strong>{{ $money($totalCost) }}</strong></div>
                    <div class="d-flex justify-content-between py-1 border-bottom"><span class="text-muted small">未税金额</span><strong>{{ $money($amount) }}</strong></div>
                    <div class="d-flex justify-content-between py-1 border-bottom"><span class="text-muted small">税额（{{ round($taxRate * 100, 2) }}%）</span><strong>{{ $money($tax) }}</strong></div>
                    <div class="d-flex justify-content-between py-1 border-bottom"><span class="text-muted small">含税总额</span><strong class="text-primary">{{ $money($total) }}</strong></div>
                    <div class="d-flex justify-content-between py-1">
                        <span class="text-muted small">毛利率</span>
                        <strong class="{{ $margin === null ? '' : ($margin < 0.1 ? 'text-danger' : 'text-success') }}">
                            {{ $margin === null ? '-' : round($margin * 100, 2).'%' }}
                        </strong>
                    </div>
                    @if ($tierHint)
                        <div class="alert alert-info py-1 px-2 small mt-2 mb-0">当前数量命中阶梯价：{{ $tierHint }}</div>
                    @endif
                    @if ($margin !== null && $margin < 0.1)
                        <div class="alert alert-warning py-1 px-2 small mt-2 mb-0">毛利率低于 10%，审批时会被重点复核。</div>
                    @endif
                </div>
            </div>

            @if ($bom)
                <div class="card">
                    <div class="card-header">BOM 速览</div>
                    <div class="card-body small">
                        <div><span class="text-muted">单号：</span><span class="font-monospace">{{ $bom->bom_code }}</span> <span class="badge bg-light text-dark border">{{ $bom->version }}</span></div>
                        <div><span class="text-muted">产品：</span>{{ $bom->product->material_code ?? '' }} {{ $bom->product->name ?? '' }}</div>
                        <div><span class="text-muted">状态：</span>{{ $bom->status }}</div>
                        <a href="{{ route('bom.show', $bom) }}" class="btn btn-sm btn-outline-secondary mt-2">打开 BOM</a>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
