@extends('layouts.admin')

@section('title', '物料待审核')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>物料待审核（{{ $materials->total() }} 个）</span>
        <a href="{{ route('materials.index') }}" class="btn btn-sm btn-outline-secondary">返回物料列表</a>
    </div>
    <div class="card-body">
        <div class="alert alert-info py-2 small">
            BOM 导入或 BOM 齐套检查自动建立的料号会进入这里。审核通过后物料启用，并自动在默认仓库补建库存卡；
            驳回则停用（保留料号便于追溯）。
        </div>

        <form class="row g-2 mb-3" method="GET">
            <div class="col-md-4">
                <input type="text" name="keyword" class="form-control form-control-sm" placeholder="编码/名称/规格" value="{{ request('keyword') }}">
            </div>
            <div class="col-md-2">
                <button class="btn btn-outline-secondary btn-sm w-100">查询</button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>物料编码</th><th>名称</th><th>规格</th><th>类型</th>
                        <th>关键属性</th><th>来源</th><th style="width:260px">审核</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($materials as $material)
                        @php
                            $attr = $attributes[$material->id] ?? [];
                            $type = \App\Support\MaterialTypeRegistry::forMaterial($material);
                            $fields = collect(\App\Support\MaterialTypeRegistry::materialFields($type))->take(4);
                        @endphp
                        <tr>
                            <td class="font-monospace">{{ $material->material_code }}</td>
                            <td>{{ $material->name }}</td>
                            <td class="small">{{ $material->spec }}</td>
                            <td><span class="badge bg-light text-dark border">{{ $material->type_label }}</span></td>
                            <td class="small">
                                @foreach ($fields as $field)
                                    @if (! empty($attr[$field['key']]))
                                        <span class="text-muted">{{ $field['label'] }}：</span>{{ $attr[$field['key']] }}&nbsp;&nbsp;
                                    @endif
                                @endforeach
                            </td>
                            <td class="small text-muted">{{ $material->remark ?? '-' }}</td>
                            <td>
                                <div class="d-flex gap-1">
                                    <form method="POST" action="{{ route('materials.approve', $material) }}">
                                        @csrf
                                        <button class="btn btn-sm btn-success">通过</button>
                                    </form>
                                    <form method="POST" action="{{ route('materials.reject', $material) }}" class="d-flex gap-1">
                                        @csrf
                                        <input type="text" name="reason" class="form-control form-control-sm" placeholder="驳回原因" style="width:110px">
                                        <button class="btn btn-sm btn-outline-danger">驳回</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">没有待审核物料</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $materials->links() }}
    </div>
</div>
@endsection
