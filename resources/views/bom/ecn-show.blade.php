@extends('layouts.admin')

@section('title', 'ECN '.$ecn->ecn_no)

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
    $editable = in_array($ecn->status, ['draft', 'rejected'], true);
@endphp

<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="font-monospace">{{ $ecn->ecn_no }}</span>
            <span class="badge {{ $statusStyles[$ecn->status] ?? 'bg-light text-dark' }} ms-1">{{ $ecn->statusLabel() }}</span>
            <span class="ms-2">{{ $ecn->title }}</span>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if ($editable)
                <form method="POST" action="{{ route('bom.ecns.submit', $ecn) }}">
                    @csrf
                    <button class="btn btn-sm btn-primary"><i class="fa-solid fa-paper-plane me-1"></i>提交审批</button>
                </form>
            @endif
            @if ($ecn->status === 'submitted')
                @can('bom.approve')
                <form method="POST" action="{{ route('bom.ecns.approve', $ecn) }}">
                    @csrf
                    <button class="btn btn-sm btn-success"><i class="fa-solid fa-check me-1"></i>批准</button>
                </form>
                <form method="POST" action="{{ route('bom.ecns.reject', $ecn) }}">
                    @csrf
                    <input type="hidden" name="comment" value="审批驳回">
                    <button class="btn btn-sm btn-outline-danger">驳回</button>
                </form>
                @endcan
            @endif
            @if ($ecn->status === 'approved')
                @can('bom.approve')
                <form method="POST" action="{{ route('bom.ecns.apply', $ecn) }}" onsubmit="return confirm('将变更写入 BOM 并升版（BOM 会退回草稿待重审），确认？')">
                    @csrf
                    <button class="btn btn-sm btn-success"><i class="fa-solid fa-bolt me-1"></i>应用到 BOM</button>
                </form>
                @endcan
            @endif
            @if (in_array($ecn->status, ['applied', 'rejected'], true))
                <form method="POST" action="{{ route('bom.ecns.close', $ecn) }}">
                    @csrf
                    <button class="btn btn-sm btn-outline-secondary">关闭变更单</button>
                </form>
            @endif
            <a href="{{ route('bom.ecns') }}" class="btn btn-sm btn-outline-secondary">返回列表</a>
        </div>
    </div>
    <div class="card-body">
        <div class="row small g-3">
            <div class="col-md-4">
                <span class="text-muted">BOM：</span>
                @if ($ecn->bom)
                    <a href="{{ route('bom.show', $ecn->bom) }}" class="font-monospace text-decoration-none">{{ $ecn->bom->bom_code }}</a>
                    <span class="badge bg-light text-dark border">{{ $ecn->bom->version }}</span>
                    {{ $ecn->bom->product->name ?? '' }}
                @endif
            </div>
            <div class="col-md-2"><span class="text-muted">变更类型：</span>{{ $ecn->typeLabel() }}</div>
            <div class="col-md-2"><span class="text-muted">申请人：</span>{{ $ecn->requester->identity_label ?? '-' }}</div>
            <div class="col-md-2"><span class="text-muted">生效日期：</span>{{ $ecn->effective_date?->format('Y-m-d') ?? '-' }}</div>
            <div class="col-md-2"><span class="text-muted">批准人：</span>{{ $ecn->approver->identity_label ?? '-' }}</div>
            <div class="col-md-6"><span class="text-muted">变更原因：</span>{{ $ecn->reason ?: '-' }}</div>
            <div class="col-md-6"><span class="text-muted">影响范围：</span>{{ $ecn->impact ?: '-' }}</div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between">
                <span>变更明细（{{ count((array) $ecn->items) }} 行）</span>
                <span class="text-muted small">应用时按 新增/修改/删除 逐条落到 BOM 分表</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                    <tr><th>动作</th><th>物料编码</th><th class="text-end">目标用量</th><th>单位</th><th>备注</th>@if ($editable)<th></th>@endif</tr>
                    </thead>
                    <tbody>
                    @forelse ((array) $ecn->items as $index => $item)
                        <tr>
                            <td>
                                <span class="badge {{ $item['action'] === 'remove' ? 'bg-danger-subtle text-danger' : ($item['action'] === 'add' ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary') }}">
                                    {{ \App\Models\Bom\BomEcn::ACTIONS[$item['action']] ?? $item['action'] }}
                                </span>
                            </td>
                            <td class="font-monospace">{{ $item['material_code'] ?? '#'.$item['material_id'] }}</td>
                            <td class="text-end">{{ $item['qty'] ?? '-' }}</td>
                            <td>{{ $item['unit'] ?? '-' }}</td>
                            <td class="small text-muted">{{ $item['remark'] ?? '' }}</td>
                            @if ($editable)
                                <td class="text-end">
                                    <form method="POST" action="{{ route('bom.ecns.items.destroy', $ecn) }}">
                                        @csrf @method('DELETE')
                                        <input type="hidden" name="index" value="{{ $index }}">
                                        <button class="btn btn-sm btn-outline-danger py-0">移除</button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-3">尚未添加变更明细</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($editable)
                <div class="card-body border-top">
                    <form method="POST" action="{{ route('bom.ecns.items.store', $ecn) }}" class="row g-2 align-items-end">
                        @csrf
                        <div class="col-md-2">
                            <label class="form-label small">动作</label>
                            <select name="action" class="form-select form-select-sm">
                                <option value="update">修改用量</option>
                                <option value="add">新增行</option>
                                <option value="remove">删除行</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">物料编码</label>
                            <input name="material_code" list="ecn-material-list" class="form-control form-control-sm" required placeholder="输入编码">
                            <datalist id="ecn-material-list">
                                @foreach ($materials as $material)
                                    <option value="{{ $material->material_code }}">{{ $material->name }}</option>
                                @endforeach
                            </datalist>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">目标用量</label>
                            <input name="qty" type="number" step="0.001" min="0" class="form-control form-control-sm" value="1">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">单位</label>
                            <input name="unit" class="form-control form-control-sm" maxlength="8">
                        </div>
                        <div class="col-md-2">
                            <button class="btn btn-sm btn-outline-primary w-100">追加明细</button>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">变更时间线</div>
            <div class="card-body">
                <ul class="list-unstyled mb-0 small">
                    @foreach ($ecn->events as $event)
                        <li class="d-flex gap-2 mb-3">
                            <div class="text-primary pt-1"><i class="fa-solid fa-circle-dot"></i></div>
                            <div>
                                <div><strong>{{ $event->actionLabel() }}</strong>
                                    <span class="text-muted">{{ $event->actor->identity_label ?? '系统' }}</span>
                                </div>
                                <div class="text-muted">{{ $event->created_at?->format('Y-m-d H:i') }}</div>
                                @if ($event->comment)
                                    <div>{{ $event->comment }}</div>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection
