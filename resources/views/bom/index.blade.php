@extends('layouts.admin')

@section('title', 'BOM管理')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>BOM列表（共 {{ $boms->total() }} 条）</span>
        @can('bom.import')
        <a href="{{ route('bom.import') }}" class="btn btn-primary btn-sm"><i class="fa-solid fa-file-import me-1"></i>从设计软件导入</a>
        @endcan
    </div>
    <div class="card-body">
        <form class="row g-2 mb-3" method="GET">
            <div class="col-md-4">
                <input type="text" name="keyword" class="form-control form-control-sm" placeholder="BOM编码/产品名称" value="{{ request('keyword') }}">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">全部状态</option>
                    @foreach (\App\Enums\BomStatus::options() as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <button class="btn btn-outline-secondary btn-sm w-100">查询</button>
            </div>
        </form>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>BOM编码</th>
                        <th>产品</th>
                        <th>版本</th>
                        <th>状态</th>
                        <th>物料构成</th>
                        <th>齐套</th>
                        <th>创建人</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($boms as $bom)
                    <tr>
                        <td><span class="font-monospace">{{ $bom->bom_code }}</span></td>
                        <td>
                            {{ $bom->product->material_code ?? '-' }}
                            <div class="small text-muted">{{ $bom->product->name ?? '' }}</div>
                        </td>
                        <td>{{ $bom->version }}</td>
                        <td>
                            @php $label = \App\Enums\BomStatus::tryFrom((string) $bom->status)?->label() ?? $bom->status; @endphp
                            @if ($bom->status === 'approved') <span class="badge bg-success">{{ $label }}</span>
                            @elseif ($bom->status === 'draft') <span class="badge bg-secondary">{{ $label }}</span>
                            @elseif ($bom->status === 'pending') <span class="badge bg-warning text-dark">{{ $label }}</span>
                            @else <span class="badge bg-light text-muted">{{ $label }}</span> @endif
                        </td>
                        <td class="small">
                            @php $total = 0; @endphp
                            @foreach ($types as $type => $definition)
                                @php $count = (int) ($bom->{'cnt_'.$type} ?? 0); $total += $count; @endphp
                                @if ($count > 0)
                                    <span class="badge bg-light text-dark border me-1" title="{{ $definition['label'] }}">
                                        {{ $definition['short'] ?? $definition['label'] }} {{ $count }}
                                    </span>
                                @endif
                            @endforeach
                            @if ($total === 0)
                                <span class="text-muted">无明细</span>
                            @endif
                        </td>
                        <td>
                            @if ($bom->readiness === 'ok')
                                <span class="badge bg-success">齐套</span>
                            @elseif ($bom->readiness === 'shortage')
                                <span class="badge bg-danger">缺料</span>
                            @else
                                <span class="badge bg-light text-muted">未检查</span>
                            @endif
                        </td>
                        <td>{{ $bom->creator->identity_label ?? '-' }}</td>
                        <td>
                            <a href="{{ route('bom.show', $bom) }}" class="btn btn-sm btn-outline-primary">
                                <i class="fa-solid fa-list-check me-1"></i>详情
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">暂无BOM数据，可从设计软件导入</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $boms->links() }}
    </div>
</div>
@endsection
