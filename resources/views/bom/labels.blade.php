@extends('layouts.admin')

@section('title', '物料条码标签')

@section('content')
@php
    $tpl = $template;
    $w = $tpl->width_mm ?? 50;
    $h = $tpl->height_mm ?? 30;
    $fs = ($tpl->font_size ?? 9).'px';
    $perRow = $tpl->per_row ?? 3;
@endphp

<div class="card mb-3 d-print-none">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>
            条码标签打印
            @if ($tpl)
                <span class="badge bg-light text-dark border ms-1">{{ $tpl->name }} · {{ $w }}×{{ $h }}mm · {{ $tpl->codeTypeLabel() }}</span>
            @else
                <span class="badge bg-warning-subtle text-warning ms-1">未配置模板，使用默认尺寸</span>
            @endif
        </span>
        <div class="d-flex gap-2">
            <a href="{{ route('labels.templates') }}" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen-ruler me-1"></i>模板设计器</a>
            <button class="btn btn-sm btn-primary" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>打印</button>
        </div>
    </div>
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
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
                <label class="form-label small">模板</label>
                <select name="template_id" class="form-select form-select-sm">
                    @foreach (\App\Models\Bom\LabelTemplate::orderByDesc('is_default')->orderBy('id')->get() as $item)
                        <option value="{{ $item->id }}" @selected($tpl && $tpl->id === $item->id)>
                            {{ $item->name }}{{ $item->is_default ? '（默认）' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label small">份数</label>
                <input name="copies" type="number" min="1" max="50" value="{{ $copies }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small">自定义条码内容</label>
                <input name="print_text" value="{{ $codeInput }}" class="form-control form-control-sm" placeholder="留空=物料编码">
            </div>
            <div class="col-12 d-flex align-items-center gap-2">
                <button class="btn btn-sm btn-outline-primary">生成标签</button>
                <span class="text-muted small">共 {{ count($labels) }} 种物料 × {{ $copies }} 份</span>
            </div>
        </form>
    </div>
</div>

<div class="label-sheet d-flex flex-wrap gap-2">
    @foreach ($labels as $label)
        @for ($i = 0; $i < $copies; $i++)
            <div class="border rounded bg-white p-1 d-flex flex-column justify-content-between"
                 style="width: {{ $w }}mm; height: {{ $h }}mm; font-size: {{ $fs }}; overflow: hidden; page-break-inside: avoid;">
                @if ($tpl?->show_name ?? true)
                    <div class="fw-semibold text-truncate" style="line-height:1.2">{{ $label['material']->name }}</div>
                @endif
                @if ($tpl?->show_spec ?? true)
                    <div class="text-muted text-truncate" style="line-height:1.1">{{ $label['material']->spec }}</div>
                @endif
                <div class="d-flex align-items-center justify-content-between gap-1" style="flex:1; min-height:0">
                    @if ($label['qr'])
                        <div style="max-width:45%; max-height:100%">{!! $label['qr'] !!}</div>
                    @endif
                    @if ($label['code39'])
                        <div class="text-truncate" style="flex:1; max-height:100%">{!! $label['code39'] !!}</div>
                    @endif
                </div>
                <div class="d-flex justify-content-between text-muted" style="line-height:1.1">
                    <span>{{ ($tpl?->show_unit ?? true) ? '单位 '.$label['material']->unit : '' }}</span>
                    <span>{{ ($tpl?->show_date ?? true) ? now()->format('Y-m-d') : '' }}</span>
                </div>
            </div>
        @endfor
    @endforeach
    @if (! count($labels))
        <div class="text-center text-muted py-4 w-100">请选择物料后生成标签</div>
    @endif
</div>

@push('styles')
<style>
    @media print {
        body { background: #fff; }
        .sidebar, .topbar, .d-print-none, .page-header, footer { display: none !important; }
        .main-content, .content-wrapper { margin: 0 !important; padding: 0 !important; }
        .label-sheet { display: block !important; }
        .label-sheet > div { display: inline-flex; vertical-align: top; margin: 0 2mm 2mm 0; border-color: #adb5bd !important; }
        @page { margin: 6mm; }
    }
</style>
@endpush
@endsection
