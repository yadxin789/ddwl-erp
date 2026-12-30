@extends('layouts.admin')

@section('title', 'BOM 快照')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="font-monospace">{{ $bom->bom_code }}</span>
            <span class="badge bg-light text-dark border ms-1">{{ $bom->version }}</span>
            <span class="ms-2 text-muted small">{{ $bom->product->material_code ?? '' }} {{ $bom->product->name ?? '' }}</span>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('bom.show', $bom) }}" class="btn btn-sm btn-outline-secondary">返回 BOM</a>
            <a href="{{ route('bom.snapshots', $bom) }}" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-rotate me-1"></i>刷新</a>
        </div>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('bom.snapshots.store', $bom) }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-4">
                <label class="form-label small">快照标签</label>
                <input name="label" class="form-control form-control-sm" placeholder="如：ECN-202612-001 生效前" maxlength="64">
            </div>
            <div class="col-md-5">
                <label class="form-label small">备注</label>
                <input name="note" class="form-control form-control-sm" maxlength="255" placeholder="本次快照原因">
            </div>
            <div class="col-md-3">
                <button class="btn btn-sm btn-primary w-100"><i class="fa-solid fa-camera me-1"></i>生成当前快照</button>
            </div>
        </form>
        <div class="alert alert-light border small mt-3 mb-0">
            当前明细 <strong>{{ count($current) }}</strong> 行，单套材料成本
            <strong>{{ number_format(array_sum(array_column($current, 'amount')), 2) }}</strong> 元。
            快照保存的是明细与成本的历史副本，删除 BOM 或修改明细都不会影响已生成的快照。
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between">
        <span>历史快照（共 {{ $snapshots->total() }} 条）</span>
        <span class="text-muted small">对比默认以「当前 BOM」为准，也可指定另一份快照</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr>
                <th>#</th><th>标签</th><th>版本</th><th class="text-end">明细行</th><th class="text-end">单套成本</th>
                <th>创建人</th><th>时间</th><th class="text-end">操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($snapshots as $snapshot)
                <tr>
                    <td class="text-muted">{{ $snapshot->id }}</td>
                    <td>{{ $snapshot->label }}</td>
                    <td><span class="badge bg-light text-dark border">{{ $snapshot->version }}</span></td>
                    <td class="text-end">{{ $snapshot->item_count }}</td>
                    <td class="text-end">{{ number_format($snapshot->total_cost, 2) }}</td>
                    <td>{{ $snapshot->creator->identity_label ?? '-' }}</td>
                    <td class="small text-muted">{{ $snapshot->created_at?->format('Y-m-d H:i') }}</td>
                    <td class="text-end">
                        <div class="d-flex gap-1 justify-content-end">
                            <a href="{{ route('bom.snapshots.compare', [$bom, $snapshot]) }}" class="btn btn-sm btn-outline-primary">对比当前</a>
                            <form method="POST" action="{{ route('bom.snapshots.destroy', [$bom, $snapshot]) }}" onsubmit="return confirm('删除该快照？')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">删除</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-4">还没有快照，点击上方「生成当前快照」</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span class="text-muted small">共 {{ $snapshots->total() }} 条</span>
        {{ $snapshots->links() }}
    </div>
</div>
@endsection
