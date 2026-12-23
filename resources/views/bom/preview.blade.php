@extends('layouts.admin')

@section('title', 'BOM 导入预览')

@section('content')
@if ($errors->any())
    <div class="alert alert-danger py-2">
        @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
    </div>
@endif

@php
    $pendingRows = $import->rows->where('action', 'new_material')->count();
    $matchedRows = $import->rows->count() - $pendingRows;
@endphp

<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>
            导入预览 <span class="font-monospace">{{ $import->import_no }}</span>
            <span class="badge bg-light text-dark border ms-2">{{ $import->source_tool }}</span>
            <span class="text-muted small ms-2">
                目标：{{ $import->product->material_code ?? '' }} {{ $import->product->name ?? '' }}
            </span>
        </span>
        <span>
            <span class="badge bg-success me-1">匹配 {{ $matchedRows }}</span>
            <span class="badge bg-warning text-dark">自动建档 {{ $pendingRows }}</span>
            <span class="badge bg-secondary">共 {{ $import->rows->count() }} 行</span>
        </span>
    </div>
</div>

<ul class="nav nav-tabs" role="tablist">
    @foreach ($types as $type => $definition)
        @php $rows = $groups[$type] ?? collect(); @endphp
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $loop->first ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#import-tab-{{ $type }}" type="button">
                <i class="fa-solid {{ $definition['icon'] }} me-1"></i>{{ $definition['label'] }}
                <span class="badge {{ $rows->count() ? 'bg-primary' : 'bg-secondary-subtle text-secondary' }} ms-1">{{ $rows->count() }}</span>
            </button>
        </li>
    @endforeach
</ul>

<div class="tab-content border border-top-0 rounded-bottom bg-white p-3">
    @foreach ($types as $type => $definition)
        @php $rows = $groups[$type] ?? collect(); @endphp
        <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="import-tab-{{ $type }}">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>行号</th>
                            <th>{{ in_array($type, ['electronic'], true) ? '位号' : '图号/序号' }}</th>
                            <th>MPN / 料号</th>
                            <th>名称</th>
                            <th>规格</th>
                            <th>数量</th>
                            <th>匹配</th>
                            <th>内部料号</th>
                            <th>处理</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td>{{ $row->row_no }}</td>
                                <td class="small">{{ $row->raw_ref_des ?? ($row->raw_payload['drawing_no'] ?? '-') }}</td>
                                <td class="small font-monospace">{{ $row->raw_mpn ?? ($row->raw_payload['material_code'] ?? '-') }}</td>
                                <td class="small">{{ $row->raw_name ?? '-' }}</td>
                                <td class="small">{{ $row->raw_spec ?? '-' }}</td>
                                <td>{{ (float) $row->raw_qty }}</td>
                                <td>
                                    @if ($row->match_status === 'matched')
                                        <span class="badge bg-success">匹配</span>
                                    @elseif ($row->match_status === 'multiple')
                                        <span class="badge bg-warning text-dark">多候选</span>
                                    @elseif ($row->match_status === 'manual')
                                        <span class="badge bg-info text-dark">已建档</span>
                                    @else
                                        <span class="badge bg-secondary">待建档</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($row->matchedMaterial)
                                        <span class="font-monospace small">{{ $row->matchedMaterial->material_code }}</span>
                                        <div class="small text-muted">{{ $row->matchedMaterial->name }}</div>
                                        @if ($row->matchedMaterial->approval_status === 'pending')
                                            <span class="badge bg-warning text-dark">待审核</span>
                                        @endif
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($row->match_status === 'unmatched')
                                        <form method="POST" action="{{ route('bom.import.request-material', $row) }}" class="d-flex gap-1">
                                            @csrf
                                            <select name="category_code" class="form-select form-select-sm" style="width:80px">
                                                @foreach (\App\Support\MaterialTypeRegistry::categoriesFor($type) as $c)
                                                    <option value="{{ $c }}">{{ $c }}</option>
                                                @endforeach
                                            </select>
                                            <button class="btn btn-sm btn-outline-primary">建档</button>
                                        </form>
                                    @else
                                        <span class="small text-muted">{{ $row->error_message }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">无{{ $definition['label'] }}行</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>

@if ($unclassified->isNotEmpty())
    <div class="alert alert-warning mt-3 py-2">
        有 {{ $unclassified->count() }} 行未能判断物料类型，将按电子料导入，请检查文件表头。
    </div>
@endif

<div class="mt-3 d-flex gap-2 align-items-center">
    <form method="POST" action="{{ route('bom.import.confirm', $import) }}">
        @csrf
        <button class="btn btn-primary"><i class="fa-solid fa-check me-1"></i>确认导入（生成 draft BOM）</button>
    </form>
    <a href="{{ route('bom.import') }}" class="btn btn-outline-secondary">重新上传</a>
    @if ($pendingRows > 0)
        <span class="text-muted small">
            {{ $pendingRows }} 行未匹配料号，确认导入时将自动建档（待审核），事后在「物料待审核」中审批。
        </span>
    @endif
</div>
@endsection
