@extends('layouts.admin')

@section('title', 'BOM 健康检查')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="font-monospace">{{ $bom->bom_code }}</span>
            <span class="badge bg-light text-dark border ms-1">{{ $bom->version }}</span>
            <span class="ms-2 text-muted small">{{ $bom->product->material_code ?? '' }} {{ $bom->product->name ?? '' }}</span>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('bom.health', $bom) }}" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-rotate me-1"></i>重新检查</a>
            <a href="{{ route('bom.show', $bom) }}" class="btn btn-sm btn-outline-secondary">返回 BOM</a>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-6 col-md-2">
                <div class="border rounded p-2 text-center">
                    <div class="text-muted small">问题总数</div>
                    <div class="fs-4 {{ $summary['total'] ? 'text-danger' : 'text-success' }}">{{ $summary['total'] }}</div>
                </div>
            </div>
            @foreach (\App\Services\BomHealthService::CODES as $code => $label)
                <div class="col-6 col-md-2">
                    <div class="border rounded p-2 text-center">
                        <div class="text-muted small">{{ $label }}</div>
                        <div class="fs-5 {{ ($summary[$code] ?? 0) ? 'text-warning' : 'text-success' }}">{{ $summary[$code] ?? 0 }}</div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="alert alert-light border small mt-3 mb-0">
            检查项：同一类型下同一物料重复出现、用量为 0 或负数、未维护标准成本（按 0 计价）、子阶 BOM 循环引用、物料停用或已删除。
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">问题清单</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr><th>级别</th><th>类型</th><th>说明</th><th>物料类型</th><th>物料编码</th></tr>
            </thead>
            <tbody>
            @forelse ($issues as $issue)
                <tr>
                    <td>
                        <span class="badge {{ $issue['level'] === 'error' ? 'bg-danger' : 'bg-warning text-dark' }}">
                            {{ $issue['level'] === 'error' ? '错误' : '警告' }}
                        </span>
                    </td>
                    <td>{{ $issue['code_label'] }}</td>
                    <td>{{ $issue['message'] }}</td>
                    <td class="small text-muted">{{ $issue['type'] ? \App\Support\MaterialTypeRegistry::label($issue['type']) : '-' }}</td>
                    <td class="font-monospace small">{{ $issue['material_code'] ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-success py-4"><i class="fa-solid fa-circle-check me-1"></i>未发现问题，BOM 结构健康</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
