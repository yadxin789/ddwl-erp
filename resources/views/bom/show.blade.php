@extends('layouts.admin')

@section('title', 'BOM详情')

@section('content')
@php
    $statusLabel = \App\Enums\BomStatus::tryFrom((string) $bom->status)?->label() ?? $bom->status;
    $isDraft = $bom->status === 'draft';
@endphp

<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="font-monospace">{{ $bom->bom_code }}</span>
            <span class="badge bg-light text-dark border ms-2">{{ $bom->version }}</span>
            @if ($bom->status === 'approved')
                <span class="badge bg-success ms-1">{{ $statusLabel }}</span>
            @elseif ($isDraft)
                <span class="badge bg-secondary ms-1">{{ $statusLabel }}</span>
            @else
                <span class="badge bg-light text-muted ms-1">{{ $statusLabel }}</span>
            @endif
            @if ($bom->readiness === 'ok')
                <span class="badge bg-success-subtle text-success border border-success ms-1"><i class="fa-solid fa-boxes-stacked me-1"></i>库存齐套</span>
            @elseif ($bom->readiness === 'shortage')
                <span class="badge bg-danger-subtle text-danger border border-danger ms-1"><i class="fa-solid fa-triangle-exclamation me-1"></i>存在缺料</span>
            @endif
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown">
                    <i class="fa-solid fa-screwdriver-wrench me-1"></i>BOM 工具
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="{{ route('bom.snapshots', $bom) }}"><i class="fa-solid fa-camera me-2"></i>快照与版本对比</a></li>
                    <li><a class="dropdown-item" href="{{ route('bom.ecns') }}"><i class="fa-solid fa-code-branch me-2"></i>ECN 变更中心</a></li>
                <li><a class="dropdown-item" href="{{ route('bom.editor', $bom) }}"><i class="fa-solid fa-table-cells-large me-2"></i>行内编辑明细</a></li>
                <li><a class="dropdown-item" href="{{ route('bom.templates.index') }}"><i class="fa-solid fa-layer-group me-2"></i>BOM 项目模板</a></li>
                <li><a class="dropdown-item" href="{{ route('quotations.index') }}"><i class="fa-solid fa-file-invoice-dollar me-2"></i>报价单</a></li>
                <li><a class="dropdown-item" href="{{ route('labels.templates') }}"><i class="fa-solid fa-qrcode me-2"></i>标签模板设计</a></li>
                    <li><a class="dropdown-item" href="{{ route('bom.attachments', $bom) }}"><i class="fa-solid fa-folder-open me-2"></i>文档中心</a></li>
                    <li><a class="dropdown-item" href="{{ route('bom.price-tiers', $bom) }}"><i class="fa-solid fa-tags me-2"></i>报价阶梯</a></li>
                    <li><a class="dropdown-item" href="{{ route('bom.health', $bom) }}"><i class="fa-solid fa-stethoscope me-2"></i>健康检查</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="{{ route('bom.export', $bom) }}"><i class="fa-solid fa-file-excel me-2"></i>导出 Excel</a></li>
                    <li><a class="dropdown-item" href="{{ route('bom.print', $bom) }}" target="_blank"><i class="fa-solid fa-file-pdf me-2"></i>导出 PDF（打印）</a></li>
                    <li><a class="dropdown-item" href="{{ route('materials.labels') }}"><i class="fa-solid fa-barcode me-2"></i>条码标签</a></li>
                </ul>
            </div>
            @can('bom.approve')
            <form method="POST" action="{{ route('bom.stockcheck', $bom) }}">
                @csrf
                <button class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-magnifying-glass-chart me-1"></i>齐套检查</button>
            </form>
            @endcan
            @if ($isDraft)
                @can('bom.approve')
                <form method="POST" action="{{ route('bom.approve', $bom) }}">
                    @csrf
                    <button class="btn btn-sm btn-success"><i class="fa-solid fa-check me-1"></i>审核通过（自动检查库存）</button>
                </form>
                @endcan
            @endif
            <a href="{{ route('bom.index') }}" class="btn btn-sm btn-outline-secondary">返回列表</a>
        </div>
    </div>
    <div class="card-body py-3">
        <div class="row small">
            <div class="col-md-4">
                <span class="text-muted">产品：</span>
                <span class="font-monospace">{{ $bom->product->material_code ?? '-' }}</span>
                {{ $bom->product->name ?? '' }}
            </div>
            <div class="col-md-2"><span class="text-muted">物料总数：</span>{{ $totals['total'] }}</div>
            <div class="col-md-2"><span class="text-muted">创建人：</span>{{ $bom->creator->identity_label ?? '-' }}</div>
            <div class="col-md-4">
                <span class="text-muted">最近检查：</span>
                {{ $bom->last_checked_at?->format('Y-m-d H:i') ?? '未检查' }}
            </div>
        </div>
    </div>
</div>

<ul class="nav nav-tabs" role="tablist">
    @foreach ($groups as $type => $group)
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $loop->first ? 'active' : '' }}" id="tab-btn-{{ $type }}"
                    data-bs-toggle="tab" data-bs-target="#tab-{{ $type }}" type="button" role="tab">
                <i class="fa-solid {{ $group['icon'] }} me-1"></i>{{ $group['label'] }}
                <span class="badge {{ $group['count'] > 0 ? 'bg-primary' : 'bg-secondary-subtle text-secondary' }} ms-1">{{ $group['count'] }}</span>
            </button>
        </li>
    @endforeach
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-btn-check" data-bs-toggle="tab" data-bs-target="#tab-check" type="button" role="tab">
            <i class="fa-solid fa-clipboard-check me-1"></i>齐套检查
            @if ($latestCheck)
                <span class="badge {{ $latestCheck->status === 'ok' ? 'bg-success' : 'bg-danger' }} ms-1">
                    {{ $latestCheck->status === 'ok' ? '齐套' : $latestCheck->shortage_items . ' 项缺料' }}
                </span>
            @endif
        </button>
    </li>
</ul>

<div class="tab-content border border-top-0 rounded-bottom bg-white p-3">
    @foreach ($groups as $type => $group)
        <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="tab-{{ $type }}" role="tabpanel">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="width:46px">#</th>
                            @foreach ($group['columns'] as $column)
                                <th style="width:{{ $column['width'] ?? 'auto' }}px">{{ $column['label'] }}</th>
                            @endforeach
                            @if ($isDraft)
                                <th style="width:60px">操作</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($group['rows'] as $index => $row)
                            <tr>
                                <td class="text-muted">{{ $index + 1 }}</td>
                                @foreach ($group['columns'] as $column)
                                    <td class="{{ in_array($column['key'], ['material_code', 'mpn', 'drawing_no'], true) ? 'font-monospace small' : '' }}">
                                        {!! nl2br(e(\App\Support\BomRowPresenter::cell($row, $column))) !!}
                                    </td>
                                @endforeach
                                @if ($isDraft)
                                    <td>
                                        <form method="POST" action="{{ route('bom.lines.destroy', [$bom, $type, $row['id']]) }}"
                                              onsubmit="return confirm('删除该明细行？')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger py-0 px-1"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($group['columns']) + 2 }}" class="text-center text-muted py-4">
                                    暂无{{ $group['label'] }}明细
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($isDraft)
                <form method="POST" action="{{ route('bom.lines.store', $bom) }}" class="row g-2 align-items-end bg-light border rounded p-2 mt-2">
                    @csrf
                    <input type="hidden" name="type" value="{{ $type }}">
                    <div class="col-md-3">
                        <label class="form-label small mb-0">物料编码</label>
                        <input type="text" name="material_code" class="form-control form-control-sm" placeholder="输入物料编码，如 EL-2026-0001" required>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label small mb-0">用量</label>
                        <input type="number" step="0.0001" min="0.0001" name="qty" class="form-control form-control-sm" value="1" required>
                    </div>
                    <div class="col-md-1">
                        <label class="form-label small mb-0">单位</label>
                        <input type="text" name="unit" class="form-control form-control-sm" value="PCS">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label small mb-0">损耗%</label>
                        <input type="number" step="0.01" min="0" max="100" name="loss_rate" class="form-control form-control-sm" value="0">
                    </div>
                    @if ($type === 'electronic')
                        <div class="col-md-2">
                            <label class="form-label small mb-0">位号</label>
                            <input type="text" name="designator" class="form-control form-control-sm" placeholder="R1,R2">
                        </div>
                    @endif
                    <div class="col-md-3">
                        <label class="form-label small mb-0">备注</label>
                        <input type="text" name="remark" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-1">
                        <button class="btn btn-sm btn-primary w-100">添加</button>
                    </div>
                </form>
                <div class="small text-muted mt-1">
                    提示：{{ $group['label'] }}只能添加该类型的物料；物料编码不存在时请先到「物料主数据」建档。
                </div>
            @endif
        </div>
    @endforeach

    <div class="tab-pane fade" id="tab-check" role="tabpanel">
        @if ($latestCheck)
            <div class="row g-2 mb-3">
                <div class="col-md-3"><div class="border rounded p-2"><div class="text-muted small">物料项数</div><div class="fs-5">{{ $latestCheck->total_items }}</div></div></div>
                <div class="col-md-3"><div class="border rounded p-2"><div class="text-muted small">库存齐套</div><div class="fs-5 text-success">{{ $latestCheck->ok_items }}</div></div></div>
                <div class="col-md-3"><div class="border rounded p-2"><div class="text-muted small">缺料/无库存</div><div class="fs-5 text-danger">{{ $latestCheck->shortage_items }}</div></div></div>
                <div class="col-md-3"><div class="border rounded p-2"><div class="text-muted small">仓库自动建档</div><div class="fs-5">{{ $latestCheck->missing_stock_items }}</div></div></div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>类型</th><th>物料编码</th><th>名称</th>
                            <th class="text-end">单台需求</th><th class="text-end">可用库存</th>
                            <th class="text-end">缺口</th><th>状态</th><th>说明</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($latestCheck->lines as $line)
                            <tr>
                                <td class="small">{{ \App\Support\MaterialTypeRegistry::label($line->material_type ?? 'assembly') }}</td>
                                <td class="font-monospace small">{{ $line->material->material_code ?? '-' }}</td>
                                <td class="small">{{ $line->material->name ?? '-' }}</td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->required_qty, 4, '.', ''), '0'), '.') }}</td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->available_qty, 4, '.', ''), '0'), '.') }}</td>
                                <td class="text-end {{ (float) $line->shortage_qty > 0 ? 'text-danger fw-semibold' : 'text-muted' }}">
                                    {{ rtrim(rtrim(number_format((float) $line->shortage_qty, 4, '.', ''), '0'), '.') }}
                                </td>
                                <td>
                                    @if ($line->stock_status === 'ok')
                                        <span class="badge bg-success-subtle text-success border border-success">齐套</span>
                                    @elseif ($line->stock_status === 'short')
                                        <span class="badge bg-warning-subtle text-warning border border-warning">数量不足</span>
                                    @else
                                        <span class="badge bg-danger-subtle text-danger border border-danger">无库存</span>
                                    @endif
                                </td>
                                <td class="small text-muted">{{ $line->remark }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-center text-muted py-5">
                还没有做过齐套检查。BOM 审核通过时会自动检查；也可以点右上角「齐套检查」立即执行。
            </div>
        @endif

        @if ($checks->count() > 1)
            <hr>
            <div class="small text-muted mb-2">检查历史</div>
            <table class="table table-sm">
                <thead class="table-light"><tr><th>检查单号</th><th>触发</th><th>结果</th><th>项数</th><th>缺料</th><th>时间</th></tr></thead>
                <tbody>
                @foreach ($checks as $check)
                    <tr>
                        <td class="font-monospace small">{{ $check->check_no }}</td>
                        <td class="small">{{ $check->trigger === 'approve' ? '审核触发' : '手动检查' }}</td>
                        <td>
                            @if ($check->status === 'ok')
                                <span class="badge bg-success">齐套</span>
                            @else
                                <span class="badge bg-danger">缺料</span>
                            @endif
                        </td>
                        <td>{{ $check->total_items }}</td>
                        <td>{{ $check->shortage_items }}</td>
                        <td class="small text-muted">{{ $check->created_at?->format('Y-m-d H:i') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>

@push('scripts')
<script>
    // 支持从 URL hash 定位到具体标签页（新增/删除明细后回到原标签）
    document.addEventListener('DOMContentLoaded', function () {
        var hash = window.location.hash;
        if (hash && document.querySelector('[data-bs-target="' + hash + '"]')) {
            var trigger = document.querySelector('[data-bs-target="' + hash + '"]');
            if (window.bootstrap && bootstrap.Tab) {
                bootstrap.Tab.getOrCreateInstance(trigger).show();
            }
        }
    });
</script>
@endpush
@endsection
