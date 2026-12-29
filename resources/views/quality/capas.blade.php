@extends('layouts.admin')

@section('title', '纠正措施 CAPA')

@section('content')
@if (session('success'))
    <div class="alert alert-success py-2">{{ session('success') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
@endif

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">登记纠正措施</div>
            <div class="card-body">
                <form method="POST" action="{{ route('quality.capas.store') }}">
                    @csrf
                    <div class="mb-2"><label class="form-label small">问题描述</label><textarea name="problem" rows="2" class="form-control form-control-sm" required></textarea></div>
                    <div class="mb-2"><label class="form-label small">根本原因</label><textarea name="root_cause" rows="2" class="form-control form-control-sm"></textarea></div>
                    <div class="mb-2"><label class="form-label small">纠正措施</label><textarea name="action" rows="2" class="form-control form-control-sm" required></textarea></div>
                    <div class="mb-2">
                        <label class="form-label small">责任人</label>
                        <select name="owner_id" class="form-select form-select-sm">
                            <option value="">—</option>
                            @foreach ($owners as $owner)
                                <option value="{{ $owner->id }}">{{ $owner->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2"><label class="form-label small">要求完成日期</label><input type="date" name="due_date" class="form-control form-control-sm"></div>
                    <button class="btn btn-primary btn-sm w-100">登记</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>纠正措施（共 {{ $capas->total() }} 条）</span>
                <form method="GET">
                    <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">全部状态</option>
                        <option value="open" @selected(request('status') === 'open')>进行中</option>
                        <option value="closed" @selected(request('status') === 'closed')>已关闭</option>
                    </select>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>编号</th><th>问题</th><th>措施</th><th>责任人</th><th>期限</th><th>状态</th><th class="text-end">操作</th></tr>
                        </thead>
                        <tbody>
                        @forelse ($capas as $capa)
                            <tr>
                                <td class="font-monospace">{{ $capa->ca_no }}</td>
                                <td class="small" style="max-width:14rem">{{ $capa->problem }}</td>
                                <td class="small" style="max-width:14rem">{{ $capa->action }}</td>
                                <td>{{ $capa->owner?->name ?? '—' }}</td>
                                <td>{{ $capa->due_date?->format('Y-m-d') ?? '—' }}</td>
                                <td>
                                    @if ($capa->status === 'closed')
                                        <span class="badge bg-secondary">已关闭</span>
                                    @else
                                        <span class="badge bg-warning text-dark">进行中</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if ($capa->status !== 'closed' && auth()->user()?->can('quality.capa.manage'))
                                        <form method="POST" action="{{ route('quality.capas.close', $capa) }}">
                                            @csrf
                                            <button class="btn btn-outline-secondary btn-sm">关闭</button>
                                        </form>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">暂无纠正措施记录。</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        {{ $capas->links() }}
    </div>
</div>
@endsection
