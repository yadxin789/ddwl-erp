@extends('layouts.admin')

@section('title', '模板 '.$template->code)

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="font-monospace fw-semibold">{{ $template->code }}</span>
            <span class="ms-2">{{ $template->name }}</span>
            <span class="badge bg-light text-dark border ms-1">{{ $template->item_count }} 行</span>
            @if ($template->product_category)
                <span class="badge bg-info-subtle text-info ms-1">{{ $template->product_category }}</span>
            @endif
        </div>
        <a href="{{ route('bom.templates.index') }}" class="btn btn-sm btn-outline-secondary">返回列表</a>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-3">{{ $template->description ?: '无说明' }}</p>

        @can('bom.template.manage')
            <form method="POST" action="{{ route('bom.templates.apply', $template) }}" class="row g-2 align-items-end border rounded p-3 bg-light-subtle">
                @csrf
                <div class="col-md-3">
                    <label class="form-label small">新 BOM 编码 <span class="text-danger">*</span></label>
                    <input name="bom_code" value="{{ old('bom_code', 'BOM-'.now()->format('Ymd').'-01') }}"
                           class="form-control form-control-sm @error('bom_code') is-invalid @enderror" required maxlength="32">
                    @error('bom_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label small">成品物料编码 <span class="text-danger">*</span></label>
                    <input name="product_material_code" value="{{ old('product_material_code') }}"
                           list="material-codes" class="form-control form-control-sm @error('product_material_code') is-invalid @enderror"
                           placeholder="如 FG01-0001" required maxlength="64">
                    @error('product_material_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <datalist id="material-codes">
                        @foreach ($materials as $material)
                            <option value="{{ $material->material_code }}">{{ $material->name }}</option>
                        @endforeach
                    </datalist>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">版本</label>
                    <input name="version" value="{{ old('version', 'V1') }}" class="form-control form-control-sm" maxlength="16">
                </div>
                <div class="col-md-2">
                    <label class="form-label small">生效日期</label>
                    <input name="effective_date" type="date" value="{{ old('effective_date', now()->toDateString()) }}" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <button class="btn btn-sm btn-primary w-100">按模板生成 BOM</button>
                </div>
            </form>
        @endcan
    </div>
</div>

<div class="card">
    <div class="card-header">模板明细（{{ count($template->items ?? []) }} 行）</div>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
            <tr>
                <th>#</th><th>物料编码</th><th>物料名称</th><th>类型</th>
                <th class="text-end">用量</th><th>单位</th><th class="text-end">损耗率</th>
                <th>位号</th><th>备注</th>
            </tr>
            </thead>
            <tbody>
            @forelse (($template->items ?? []) as $index => $item)
                <tr>
                    <td class="text-muted">{{ $index + 1 }}</td>
                    <td class="font-monospace">{{ $item['material_code'] ?? '-' }}</td>
                    <td>{{ $item['name'] ?? '-' }}</td>
                    <td class="small text-muted">{{ $item['type'] ?? '-' }}</td>
                    <td class="text-end">{{ $item['qty'] ?? 0 }}</td>
                    <td>{{ $item['unit'] ?? '' }}</td>
                    <td class="text-end">{{ number_format((float) ($item['loss_rate'] ?? 0) * 100, 2) }}%</td>
                    <td class="small font-monospace">{{ $item['designator'] ?? '' }}</td>
                    <td class="small text-muted text-truncate" style="max-width:200px">{{ $item['remark'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-4">模板无明细</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
