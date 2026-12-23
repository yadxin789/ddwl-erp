@extends('layouts.admin')

@section('title', '仓库物料台账')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fa-solid fa-boxes-stacked me-1"></i>仓库物料台账</span>
        <div class="d-flex gap-2 small">
            <a href="{{ route('warehouse.index') }}" class="btn btn-sm btn-outline-secondary">仓库 / 库位</a>
            <a href="{{ route('inventory.index') }}" class="btn btn-sm btn-outline-secondary">库存明细</a>
            @can('material.approve')
                <a href="{{ route('materials.pending') }}" class="btn btn-sm btn-outline-warning">待审核物料</a>
            @endcan
        </div>
    </div>
    <div class="card-body py-2">
        <div class="small text-muted">
            台账字段与 BOM 明细完全一致（同一份物料主数据 + 类型属性表），研发看到的物料结构与仓库看到的库存结构是同一套数据。
        </div>
    </div>
</div>

<ul class="nav nav-tabs">
    @foreach ($types as $key => $definition)
        <li class="nav-item">
            <a class="nav-link {{ $type === $key ? 'active' : '' }}" href="{{ route('warehouse.materials', ['type' => $key, 'keyword' => request('keyword')]) }}">
                <i class="fa-solid {{ $definition['icon'] }} me-1"></i>{{ $definition['label'] }}
                <span class="badge {{ ($typeCounts[$key] ?? 0) > 0 ? 'bg-primary' : 'bg-secondary-subtle text-secondary' }} ms-1">{{ $typeCounts[$key] ?? 0 }}</span>
            </a>
        </li>
    @endforeach
</ul>

<div class="border border-top-0 rounded-bottom bg-white p-3">
    <form class="row g-2 mb-3" method="GET">
        <input type="hidden" name="type" value="{{ $type }}">
        <div class="col-md-4">
            <input type="text" name="keyword" class="form-control form-control-sm" placeholder="物料编码 / 名称 / 规格" value="{{ request('keyword') }}">
        </div>
        <div class="col-md-2">
            <button class="btn btn-outline-secondary btn-sm w-100">查询</button>
        </div>
        <div class="col-md-6 text-end small text-muted align-self-center">
            共 {{ $materials->total() }} 个{{ $definition['label'] }}物料
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th style="width:110px">物料编码</th>
                    <th style="width:150px">名称</th>
                    <th style="width:160px">规格</th>
                    @foreach ($definition['material_fields'] as $field)
                        <th style="width:{{ $field['width'] ?? 100 }}px">{{ $field['label'] }}</th>
                    @endforeach
                    <th class="text-end" style="width:90px">现有量</th>
                    <th class="text-end" style="width:90px">占用量</th>
                    <th class="text-end" style="width:90px">可用量</th>
                    <th style="width:90px">仓库数</th>
                    <th style="width:80px">状态</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($materials as $material)
                    @php
                        $attr = $attributes[$material->id] ?? [];
                        $stock = $stocks[$material->id] ?? null;
                        $qty = (float) ($stock->qty ?? 0);
                        $reserved = (float) ($stock->reserved_qty ?? 0);
                    @endphp
                    <tr>
                        <td class="font-monospace small">{{ $material->material_code }}</td>
                        <td>{{ $material->name }}</td>
                        <td class="small">{{ $material->spec }}</td>
                        @foreach ($definition['material_fields'] as $field)
                            @php
                                $value = $attr[$field['key']] ?? null;
                                if (($field['type'] ?? 'text') === 'select' && $value && isset($field['options'][$value])) {
                                    $value = $field['options'][$value];
                                }
                            @endphp
                            <td class="small">{{ $value !== null && $value !== '' ? $value : '-' }}</td>
                        @endforeach
                        <td class="text-end">{{ rtrim(rtrim(number_format($qty, 4, '.', ''), '0'), '.') }}</td>
                        <td class="text-end text-muted">{{ rtrim(rtrim(number_format($reserved, 4, '.', ''), '0'), '.') }}</td>
                        <td class="text-end fw-semibold {{ ($qty - $reserved) > 0 ? 'text-success' : 'text-muted' }}">
                            {{ rtrim(rtrim(number_format($qty - $reserved, 4, '.', ''), '0'), '.') }}
                        </td>
                        <td>{{ $stock->warehouse_count ?? 0 }}</td>
                        <td>
                            @if ($material->approval_status === 'pending')
                                <span class="badge bg-warning text-dark">待审核</span>
                            @elseif ($material->status === 1)
                                <span class="badge bg-success">正常</span>
                            @else
                                <span class="badge bg-secondary">停用</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ 6 + count($definition['material_fields']) }}" class="text-center text-muted py-4">
                        暂无{{ $definition['label'] }}物料
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $materials->links() }}
</div>
@endsection
