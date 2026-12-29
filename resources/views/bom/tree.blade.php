@extends('layouts.admin')

@section('title', 'BOM 多阶结构 '.$bom->bom_code)

@section('content')
@if (session('success'))
    <div class="alert alert-success py-2">{{ session('success') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
@endif

<div class="card mb-3">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>{{ $bom->bom_code }} v{{ $bom->version }} — {{ $bom->product?->material_code }} {{ $bom->product?->name }}</span>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('bom.show', $bom) }}">返回 BOM 明细</a>
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('bom.index') }}">BOM 列表</a>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3 small">
            <div class="col-md-3"><span class="text-muted">结构层数：</span><strong>{{ $rollup['max_level'] }}</strong> 层</div>
            <div class="col-md-3"><span class="text-muted">展开物料行：</span><strong>{{ count($rollup['rows']) }}</strong> 行</div>
            <div class="col-md-3"><span class="text-muted">按 BOM 卷积单位成本：</span><strong>{{ number_format($productCost['rolled'], 2) }}</strong></div>
            <div class="col-md-3"><span class="text-muted">标准成本：</span>
                <strong>{{ $productCost['standard'] === null ? '未维护' : number_format($productCost['standard'], 2) }}</strong>
                @if ($productCost['variance'] !== null)
                    <span class="text-muted">（差异 {{ number_format($productCost['variance'], 2) }}）</span>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">多阶展开明细（用量与金额均按 1 台成品折算）</div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>层级</th><th>物料</th><th>名称</th><th class="text-end">单台用量</th><th>单位</th><th class="text-end">损耗%</th><th class="text-end">单价</th><th class="text-end">金额</th><th>单价来源</th><th class="text-end">反查</th></tr>
                </thead>
                <tbody>
                @forelse ($rollup['rows'] as $row)
                    <tr>
                        <td>
                            @for ($i = 1; $i < $row['level']; $i++)<span class="text-muted">│&nbsp;&nbsp;</span>@endfor
                            <span class="badge bg-light text-dark">L{{ $row['level'] }}</span>
                        </td>
                        <td class="font-monospace">
                            {{ $row['code'] }}
                            @if ($row['has_bom'] && $row['level'] === 1)
                                <span class="badge bg-info text-dark">子 BOM</span>
                            @endif
                        </td>
                        <td class="text-truncate" style="max-width:18rem">{{ $row['name'] }}</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format($row['qty'], 4), '0'), '.') }}</td>
                        <td>{{ $row['unit'] }}</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format($row['loss_rate'], 2), '0'), '.') }}</td>
                        <td class="text-end">{{ $row['unit_cost'] === null ? '—' : number_format($row['unit_cost'], 4) }}</td>
                        <td class="text-end fw-semibold">{{ $row['amount'] === null ? '—' : number_format($row['amount'], 2) }}</td>
                        <td><span class="badge bg-light text-dark">{{ $row['cost_source'] }}</span></td>
                        <td class="text-end"><a class="btn btn-outline-secondary btn-sm" href="{{ route('bom.where-used', $row['material_id']) }}">被用</a></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">该 BOM 还没有明细，先在 BOM 详情页添加物料。</td></tr>
                @endforelse
                </tbody>
                <tfoot>
                    <tr class="table-light fw-semibold">
                        <td colspan="7" class="text-end">合计（1 台）</td>
                        <td class="text-end">{{ number_format($rollup['total'], 2) }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<div class="card" id="alternates">
    <div class="card-header">替代料（同优先级按序号先到先用）</div>
    <div class="card-body">
        <div class="table-responsive mb-3">
            <table class="table table-sm align-middle">
                <thead class="table-light">
                    <tr><th>主料</th><th>替代料</th><th>优先级</th><th>备注</th><th class="text-end">操作</th></tr>
                </thead>
                <tbody>
                @forelse ($alternates as $alternate)
                    <tr>
                        <td>{{ $alternate->material_code }} {{ $alternate->material_name }}</td>
                        <td>{{ $alternate->alt_code }} {{ $alternate->alt_name }}</td>
                        <td>{{ $alternate->priority }}</td>
                        <td class="small text-muted">{{ $alternate->remark }}</td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('bom.alternates.destroy', [$bom, $alternate->id]) }}">
                                @csrf @method('DELETE')
                                <button class="btn btn-outline-danger btn-sm">删除</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-3">尚未维护替代料。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <form class="row g-2 align-items-end" method="POST" action="{{ route('bom.alternates.store', $bom) }}">
            @csrf
            <div class="col-md-4">
                <label class="form-label small">主料</label>
                <select name="material_id" class="form-select form-select-sm" required>
                    @foreach ($materials as $material)
                        <option value="{{ $material->id }}">{{ $material->material_code }} {{ $material->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small">替代料</label>
                <select name="alternate_material_id" class="form-select form-select-sm" required>
                    @foreach ($materials as $material)
                        <option value="{{ $material->id }}">{{ $material->material_code }} {{ $material->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small">优先级</label>
                <input type="number" name="priority" value="1" min="1" max="99" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary btn-sm w-100">添加替代料</button>
            </div>
        </form>
    </div>
</div>
@endsection
