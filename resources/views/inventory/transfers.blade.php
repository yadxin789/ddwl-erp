@extends('layouts.admin')

@section('title', '库存调拨')

@section('content')
@if (session('success'))
    <div class="alert alert-success py-2">{{ session('success') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
@endif

<div class="card mb-3">
    <div class="card-header">新建调拨单</div>
    <div class="card-body">
        <form method="POST" action="{{ route('inventory.transfers.store') }}">
            @csrf
            <div class="row g-2 mb-3">
                <div class="col-md-3">
                    <label class="form-label small">调出仓</label>
                    <select name="from_warehouse_id" class="form-select form-select-sm" required>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}">{{ $warehouse->warehouse_code }} {{ $warehouse->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">调入仓</label>
                    <select name="to_warehouse_id" class="form-select form-select-sm" required>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}">{{ $warehouse->warehouse_code }} {{ $warehouse->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">调拨日期</label>
                    <input type="date" name="transfer_date" value="{{ now()->toDateString() }}" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">备注</label>
                    <input name="remark" class="form-control form-control-sm">
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm align-middle" id="line-table">
                    <thead class="table-light">
                        <tr><th style="width:44%">物料</th><th style="width:16%">批号</th><th style="width:16%">数量</th><th>备注</th><th style="width:6%"></th></tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>

            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="addLine()">增加明细</button>
                <button class="btn btn-primary btn-sm">保存草稿</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>调拨单（共 {{ $transfers->total() }} 张）</span>
        <form method="GET">
            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">全部状态</option>
                <option value="draft" @selected(request('status') === 'draft')>草稿</option>
                <option value="posted" @selected(request('status') === 'posted')>已过账</option>
            </select>
        </form>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>单号</th><th>日期</th><th>调出 → 调入</th><th>明细</th><th>状态</th><th class="text-end">操作</th></tr>
                </thead>
                <tbody>
                @forelse ($transfers as $transfer)
                    <tr>
                        <td class="font-monospace">{{ $transfer->transfer_no }}</td>
                        <td>{{ $transfer->transfer_date?->format('Y-m-d') }}</td>
                        <td>{{ $transfer->fromWarehouse?->name }} → {{ $transfer->toWarehouse?->name }}</td>
                        <td class="small">
                            @foreach ($transfer->lines as $line)
                                <div>{{ $line->material?->material_code }} {{ $line->material?->name }} × {{ rtrim(rtrim(number_format($line->qty, 2), '0'), '.') }}</div>
                            @endforeach
                        </td>
                        <td>
                            @if ($transfer->status === 'posted')
                                <span class="badge bg-success">已过账</span>
                            @else
                                <span class="badge bg-warning text-dark">草稿</span>
                            @endif
                        </td>
                        <td class="text-end">
                            @if ($transfer->status === 'draft' && auth()->user()?->can('inventory.transfer.post'))
                                <form method="POST" action="{{ route('inventory.transfers.post', $transfer) }}" class="d-inline"
                                      onsubmit="return confirm('确认过账 {{ $transfer->transfer_no }}？过账后库存立即变动。')">
                                    @csrf
                                    <button class="btn btn-primary btn-sm">过账</button>
                                </form>
                            @else
                                <span class="text-muted small">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">暂无调拨单。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
{{ $transfers->links() }}
@endsection

@push('scripts')
<script>
const materialOptions = `@foreach ($materials as $material)<option value="{{ $material->id }}">{{ $material->material_code }} {{ $material->name }}</option>@endforeach`;

function addLine() {
    const tbody = document.querySelector('#line-table tbody');
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td><select name="lines[][material_id]" class="form-select form-select-sm" required>${materialOptions}</select></td>
        <td><input name="lines[][lot_no]" class="form-control form-control-sm"></td>
        <td><input type="number" step="0.01" min="0.01" name="lines[][qty]" class="form-control form-control-sm" required></td>
        <td><input name="lines[][remark]" class="form-control form-control-sm"></td>
        <td><button type="button" class="btn btn-link text-danger btn-sm" onclick="this.closest('tr').remove()">×</button></td>`;
    tbody.appendChild(tr);
}

addLine();
</script>
@endpush
