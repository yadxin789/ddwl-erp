@extends('layouts.admin')

@section('title', 'ECN 变更中心')

@section('content')
@php
    $statusStyles = [
        'draft' => 'bg-secondary-subtle text-secondary',
        'submitted' => 'bg-warning-subtle text-warning',
        'approved' => 'bg-primary-subtle text-primary',
        'rejected' => 'bg-danger-subtle text-danger',
        'applied' => 'bg-success-subtle text-success',
        'closed' => 'bg-light text-muted',
    ];
@endphp

<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>工程变更单（ECN）</span>
        <div class="d-flex gap-2 flex-wrap">
            @foreach (\App\Models\Bom\BomEcn::STATUSES as $key => $label)
                <a href="{{ route('bom.ecns', ['status' => $key]) }}"
                   class="badge text-decoration-none {{ ($counts[$key] ?? 0) ? 'bg-primary' : 'bg-light text-dark border' }}">
                    {{ $label }} {{ $counts[$key] ?? 0 }}
                </a>
            @endforeach
        </div>
    </div>
    <div class="card-body pb-2">
        <form method="GET" class="row g-2 align-items-end mb-2">
            <div class="col-md-4">
                <input name="keyword" value="{{ request('keyword') }}" class="form-control form-control-sm" placeholder="单号 / 标题">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select form-select-sm">
                    <option value="">全部状态</option>
                    @foreach (\App\Models\Bom\BomEcn::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-outline-primary w-100">筛选</button></div>
            <div class="col-md-3 text-end">
                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="collapse" data-bs-target="#ecn-create">
                    <i class="fa-solid fa-plus me-1"></i>发起变更单
                </button>
            </div>
        </form>

        <div class="collapse mb-2" id="ecn-create">
            <div class="border rounded p-3 bg-light-subtle">
                <form method="POST" action="" id="ecnCreateForm" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label small">目标 BOM</label>
                        <select name="bom_select" id="ecnBomSelect" class="form-select form-select-sm" required>
                            <option value="">选择 BOM</option>
                            @foreach ($boms as $item)
                                <option value="{{ $item->id }}">{{ $item->bom_code }} · {{ $item->product->name ?? '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">标题</label>
                        <input name="title" class="form-control form-control-sm" required maxlength="128" placeholder="如：RM02 改为替代料">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">类型</label>
                        <select name="change_type" class="form-select form-select-sm">
                            @foreach (\App\Models\Bom\BomEcn::CHANGE_TYPES as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">生效日期</label>
                        <input name="effective_date" type="date" value="{{ now()->toDateString() }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-1">
                        <button class="btn btn-sm btn-primary w-100">创建</button>
                    </div>
                    <div class="col-md-6">
                        <input name="reason" class="form-control form-control-sm" maxlength="1000" placeholder="变更原因（可选）">
                    </div>
                    <div class="col-md-6">
                        <input name="impact" class="form-control form-control-sm" maxlength="1000" placeholder="影响范围（可选）">
                    </div>
                </form>
                <div class="text-muted small mt-2">创建后在变更单详情页逐条添加「新增 / 修改 / 删除」明细，再提交审批。</div>
            </div>
        </div>
    </div>
    <script>
        document.getElementById('ecnBomSelect')?.addEventListener('change', function () {
            const form = document.getElementById('ecnCreateForm');
            form.action = this.value ? '{{ url('/bom') }}/' + this.value + '/ecn' : '';
        });
    </script>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr><th>单号</th><th>标题</th><th>BOM</th><th>类型</th><th>状态</th><th>申请人</th><th>生效日期</th><th class="text-end">操作</th></tr>
            </thead>
            <tbody>
            @forelse ($ecns as $ecn)
                <tr>
                    <td class="font-monospace">{{ $ecn->ecn_no }}</td>
                    <td>{{ $ecn->title }}</td>
                    <td>
                        @if ($ecn->bom)
                            <a href="{{ route('bom.show', $ecn->bom) }}" class="text-decoration-none font-monospace">{{ $ecn->bom->bom_code }}</a>
                        @else - @endif
                    </td>
                    <td class="small">{{ $ecn->typeLabel() }}</td>
                    <td><span class="badge {{ $statusStyles[$ecn->status] ?? 'bg-light text-dark' }}">{{ $ecn->statusLabel() }}</span></td>
                    <td>{{ $ecn->requester->identity_label ?? '-' }}</td>
                    <td class="small">{{ $ecn->effective_date?->format('Y-m-d') ?? '-' }}</td>
                    <td class="text-end"><a href="{{ route('bom.ecns.show', $ecn) }}" class="btn btn-sm btn-outline-primary">详情</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-4">暂无变更单。可在 BOM 详情页「发起变更」创建。</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span class="text-muted small">共 {{ $ecns->total() }} 条</span>
        {{ $ecns->links() }}
    </div>
</div>
@endsection
