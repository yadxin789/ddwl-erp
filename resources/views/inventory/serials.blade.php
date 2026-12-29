@extends('layouts.admin')

@section('title', '序列号追踪')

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
            <div class="card-header">登记序列号</div>
            <div class="card-body">
                <form method="POST" action="{{ route('inventory.serials.store') }}">
                    @csrf
                    <div class="mb-2"><label class="form-label small">序列号</label><input name="serial_no" class="form-control form-control-sm" required></div>
                    <div class="mb-2">
                        <label class="form-label small">物料</label>
                        <select name="material_id" class="form-select form-select-sm" required>
                            @foreach ($materials as $material)
                                <option value="{{ $material->id }}">{{ $material->material_code }} {{ $material->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2"><label class="form-label small">批号</label><input name="lot_no" class="form-control form-control-sm"></div>
                    <div class="mb-2">
                        <label class="form-label small">仓库</label>
                        <select name="warehouse_id" class="form-select form-select-sm">
                            <option value="">—</option>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}">{{ $warehouse->warehouse_code }} {{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2"><label class="form-label small">备注</label><input name="remark" class="form-control form-control-sm"></div>
                    <button class="btn btn-primary btn-sm w-100">登记</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">序列号台账（共 {{ $serials->total() }} 条）</div>
            <div class="card-body">
                <form class="row g-2 mb-3" method="GET">
                    <div class="col-md-4"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="序列号关键字"></div>
                    <div class="col-md-3">
                        <select name="material_id" class="form-select form-select-sm">
                            <option value="">全部物料</option>
                            @foreach ($materials as $material)
                                <option value="{{ $material->id }}" @selected(request('material_id') == $material->id)>{{ $material->material_code }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-select form-select-sm">
                            <option value="">全部状态</option>
                            @foreach ($statuses as $k => $v)
                                <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">查询</button></div>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle">
                        <thead class="table-light">
                            <tr><th>序列号</th><th>物料</th><th>批号</th><th>仓库</th><th>状态</th><th class="text-end">状态变更</th></tr>
                        </thead>
                        <tbody>
                        @forelse ($serials as $serial)
                            <tr>
                                <td class="font-monospace">{{ $serial->serial_no }}</td>
                                <td>{{ $serial->material?->material_code }} {{ $serial->material?->name }}</td>
                                <td>{{ $serial->lot_no ?? '—' }}</td>
                                <td>{{ $serial->warehouse?->name ?? '—' }}</td>
                                <td><span class="badge bg-light text-dark">{{ $serial->statusLabel() }}</span></td>
                                <td class="text-end">
                                    @if (auth()->user()?->can('inventory.serial.manage'))
                                        <form method="POST" action="{{ route('inventory.serials.status', $serial) }}" class="d-flex gap-1 justify-content-end">
                                            @csrf
                                            <select name="status" class="form-select form-select-sm" style="width:7rem">
                                                @foreach ($statuses as $k => $v)
                                                    <option value="{{ $k }}" @selected($serial->status === $k)>{{ $v }}</option>
                                                @endforeach
                                            </select>
                                            <button class="btn btn-outline-secondary btn-sm">保存</button>
                                        </form>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">暂无序列号记录。</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $serials->links() }}
            </div>
        </div>
    </div>
</div>
@endsection
