@extends('layouts.admin')

@section('title', '缺料清单')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fa-solid fa-triangle-exclamation text-danger me-1"></i>缺料清单（共 {{ $shortages->total() }} 张）</span>
        <a href="{{ route('production.orders') }}" class="btn btn-sm btn-outline-secondary">生产工单</a>
    </div>
    <div class="card-body">
        <form class="row g-2 mb-3" method="GET">
            <div class="col-md-3">
                <input type="text" name="keyword" class="form-control form-control-sm" placeholder="清单号 / 工单号" value="{{ request('keyword') }}">
            </div>
            <div class="col-md-2">
                <select name="status" class="form-select form-select-sm">
                    <option value="">全部状态</option>
                    <option value="open" @selected(request('status') === 'open')>未结</option>
                    <option value="closed" @selected(request('status') === 'closed')>已结</option>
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
                        <th>清单号</th><th>生产工单</th><th>产品</th><th class="text-end">计划数量</th>
                        <th class="text-end">缺料项 / BOM 项</th><th>状态</th><th>生成时间</th><th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($shortages as $shortage)
                        <tr>
                            <td class="font-monospace">{{ $shortage->shortage_no }}</td>
                            <td class="font-monospace">{{ $shortage->source_no }}</td>
                            <td>
                                {{ $shortage->product->material_code ?? '-' }}
                                <div class="small text-muted">{{ $shortage->product->name ?? '' }}</div>
                            </td>
                            <td class="text-end">{{ rtrim(rtrim(number_format((float) $shortage->plan_qty, 4, '.', ''), '0'), '.') }}</td>
                            <td class="text-end">
                                <span class="text-danger fw-semibold">{{ $shortage->shortage_items }}</span>
                                <span class="text-muted"> / {{ $shortage->total_items }}</span>
                            </td>
                            <td>
                                @if ($shortage->status === 'open')
                                    <span class="badge bg-danger">未结</span>
                                @else
                                    <span class="badge bg-secondary">已结</span>
                                @endif
                            </td>
                            <td class="small text-muted">{{ $shortage->created_at?->format('Y-m-d H:i') }}</td>
                            <td>
                                <a href="{{ route('production.shortages.show', $shortage) }}" class="btn btn-sm btn-outline-primary">查看</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">暂无缺料清单（生产工单下达时自动生成）</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $shortages->links() }}
    </div>
</div>
@endsection
