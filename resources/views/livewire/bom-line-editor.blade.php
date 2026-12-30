@php($isDraft = $bom->status === 'draft')
<div>
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <span class="font-monospace">{{ $bom->bom_code }}</span>
                <span class="badge bg-light text-dark border ms-1">{{ $bom->version }}</span>
                <span class="ms-2 text-muted small">{{ $bom->product->material_code ?? '' }} {{ $bom->product->name ?? '' }}</span>
                <span class="badge {{ $isDraft ? 'bg-secondary-subtle text-secondary' : 'bg-success-subtle text-success' }} ms-2">
                    {{ $isDraft ? '草稿 · 可编辑' : '已审核 · 只读' }}
                </span>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('bom.show', $bom) }}" class="btn btn-sm btn-outline-secondary">返回 BOM</a>
                <a href="{{ route('bom.snapshots', $bom) }}" class="btn btn-sm btn-outline-primary">快照对比</a>
            </div>
        </div>
        <div class="card-body py-2">
            <div class="text-muted small">
                改完单元格自动保存（数量 / 损耗率 / 单位 / 位号 / 备注），共 <strong>{{ $total }}</strong> 行。
                @if (! $isDraft) 已审核的 BOM 只能通过 ECN 变更，不能直接改。 @endif
            </div>
            @if ($flash)
                <div class="alert alert-success py-1 px-2 small mt-2 mb-0" wire:key="flash-{{ md5($flash) }}">{{ $flash }}</div>
            @endif
            @if ($error)
                <div class="alert alert-danger py-1 px-2 small mt-2 mb-0">{{ $error }}</div>
            @endif
        </div>
    </div>

    @if ($isDraft)
        <div class="card mb-3">
            <div class="card-header">新增明细</div>
            <div class="card-body py-2">
                <div class="row g-2 align-items-end">
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">类型</label>
                        <select wire:model="new.type" class="form-select form-select-sm">
                            @foreach ($types as $key => $definition)
                                <option value="{{ $key }}">{{ $definition['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1">物料编码</label>
                        <input wire:model="new.material_code" class="form-control form-control-sm" placeholder="如 RM01-0001">
                        @error('new.material_code')<div class="text-danger small">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-4 col-md-2">
                        <label class="form-label small mb-1">用量</label>
                        <input wire:model="new.qty" type="number" step="0.001" min="0.001" class="form-control form-control-sm">
                    </div>
                    <div class="col-4 col-md-2">
                        <label class="form-label small mb-1">单位</label>
                        <input wire:model="new.unit" class="form-control form-control-sm" placeholder="PCS">
                    </div>
                    <div class="col-4 col-md-1">
                        <label class="form-label small mb-1">损耗%</label>
                        <input wire:model="new.loss_rate" type="number" step="0.1" min="0" max="100" class="form-control form-control-sm">
                    </div>
                    <div class="col-8 col-md-2">
                        <label class="form-label small mb-1">备注</label>
                        <input wire:model="new.remark" class="form-control form-control-sm">
                    </div>
                    <div class="col-4 col-md-2">
                        <button wire:click="addRow" wire:loading.attr="disabled" class="btn btn-sm btn-primary w-100">
                            <span wire:loading.remove><i class="fa-solid fa-plus me-1"></i>添加行</span>
                            <span wire:loading>保存中…</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @foreach ($types as $type => $definition)
        @if (! empty($groups[$type]))
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span><i class="fa-solid {{ $definition['icon'] }} me-2 text-primary"></i>{{ $definition['label'] }}</span>
                    <span class="badge bg-light text-dark border">{{ count($groups[$type]) }} 行</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                        <tr>
                            <th style="min-width:130px">物料编码</th>
                            <th style="min-width:160px">名称 / 规格</th>
                            <th class="text-end" style="width:110px">用量</th>
                            <th style="width:90px">单位</th>
                            <th class="text-end" style="width:100px">损耗率%</th>
                            <th style="min-width:140px">位号</th>
                            <th style="min-width:140px">备注</th>
                            @if ($isDraft)<th style="width:60px"></th>@endif
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($groups[$type] as $row)
                            <tr wire:key="row-{{ $type }}-{{ $row['id'] }}">
                                <td class="font-monospace small">{{ $row['material_code'] }}</td>
                                <td class="small">
                                    {{ $row['name'] }}
                                    <div class="text-muted">{{ $row['spec'] }}</div>
                                </td>
                                <td class="text-end">
                                    @if ($isDraft)
                                        <input type="number" step="0.001" min="0" value="{{ $row['qty'] }}"
                                               class="form-control form-control-sm text-end"
                                               wire:change="saveCell('{{ $type }}', {{ $row['id'] }}, 'qty', $event.target.value)">
                                    @else
                                        {{ rtrim(rtrim(number_format($row['qty'], 3, '.', ''), '0'), '.') }}
                                    @endif
                                </td>
                                <td>
                                    @if ($isDraft)
                                        <input value="{{ $row['unit'] }}" class="form-control form-control-sm"
                                               wire:change="saveCell('{{ $type }}', {{ $row['id'] }}, 'unit', $event.target.value)">
                                    @else
                                        {{ $row['unit'] }}
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if ($isDraft)
                                        <input type="number" step="0.1" min="0" max="100" value="{{ $row['loss_rate'] }}"
                                               class="form-control form-control-sm text-end"
                                               wire:change="saveCell('{{ $type }}', {{ $row['id'] }}, 'loss_rate', $event.target.value)">
                                    @else
                                        {{ $row['loss_rate'] }}
                                    @endif
                                </td>
                                <td>
                                    @if ($isDraft)
                                        <input value="{{ $row['designator'] }}" class="form-control form-control-sm"
                                               wire:change="saveCell('{{ $type }}', {{ $row['id'] }}, 'designator', $event.target.value)">
                                    @else
                                        <span class="small">{{ $row['designator'] }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($isDraft)
                                        <input value="{{ $row['remark'] }}" class="form-control form-control-sm"
                                               wire:change="saveCell('{{ $type }}', {{ $row['id'] }}, 'remark', $event.target.value)">
                                    @else
                                        <span class="small text-muted">{{ $row['remark'] }}</span>
                                    @endif
                                </td>
                                @if ($isDraft)
                                    <td class="text-end">
                                        <button class="btn btn-sm btn-outline-danger py-0"
                                                wire:click="deleteRow('{{ $type }}', {{ $row['id'] }})"
                                                wire:confirm="删除该行？">删除</button>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endforeach

    @if ($total === 0)
        <div class="alert alert-light border text-center text-muted">该 BOM 还没有明细，用上方表单添加第一行。</div>
    @endif
</div>
