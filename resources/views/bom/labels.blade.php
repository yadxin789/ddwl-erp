@extends('layouts.admin')

@section('title', '物料条码标签')

@section('content')
<div class="card mb-3 d-print-none">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>条码标签打印（Code 39，离线生成）</span>
        <button class="btn btn-sm btn-primary" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>打印</button>
    </div>
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label small">选择物料（可多选）</label>
                <select name="material_ids[]" multiple class="form-select form-select-sm" size="6">
                    @foreach ($materials as $material)
                        <option value="{{ $material->id }}" @selected(in_array($material->id, (array) request('material_ids', [])))>
                            {{ $material->material_code }} · {{ $material->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small">或按编码（逗号分隔）</label>
                <input name="material_code" value="{{ request('material_code') }}" class="form-control form-control-sm" placeholder="RM01-0001,FG01-0001">
            </div>
            <div class="col-md-2">
                <label class="form-label small">每张份数</label>
                <input name="copies" type="number" min="1" max="50" value="{{ $copies }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small">自定义条码内容</label>
                <input name="print_text" value="{{ $codeInput }}" class="form-control form-control-sm" placeholder="留空=物料编码">
            </div>
            <div class="col-12">
                <button class="btn btn-sm btn-outline-primary">生成标签</button>
                <span class="text-muted small ms-2">共 {{ count($labels) }} 种物料 × {{ $copies }} 份</span>
            </div>
        </form>
    </div>
</div>

<div class="label-sheet row g-2">
    @foreach ($labels as $label)
        @for ($i = 0; $i < $copies; $i++)
            <div class="col-6 col-md-4 col-lg-3">
                <div class="border rounded p-2 bg-white h-100">
                    <div class="fw-semibold small text-truncate">{{ $label['material']->name }}</div>
                    <div class="text-muted small text-truncate">{{ $label['material']->spec }}</div>
                    <div class="text-center my-1">{!! $label['svg'] !!}</div>
                    <div class="d-flex justify-content-between small text-muted">
                        <span>单位：{{ $label['material']->unit ?: '-' }}</span>
                        <span>{{ now()->format('Y-m-d') }}</span>
                    </div>
                </div>
            </div>
        @endfor
    @endforeach
    @if (! count($labels))
        <div class="col-12 text-center text-muted py-4">请选择物料后生成标签</div>
    @endif
</div>

@push('styles')
<style>
    @media print {
        body { background: #fff; }
        .sidebar, .topbar, .d-print-none, .page-header, footer { display: none !important; }
        .main-content, .content-wrapper { margin: 0 !important; padding: 0 !important; }
        .label-sheet .col-6, .label-sheet .col-md-4, .label-sheet .col-lg-3 { width: 33.333% !important; }
        .label-sheet .border { border-color: #adb5bd !important; }
        @page { margin: 8mm; }
    }
</style>
@endpush
@endsection
