@extends('layouts.admin')

@section('title', 'BOM 文档中心')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <span class="font-monospace">{{ $bom->bom_code }}</span>
            <span class="badge bg-light text-dark border ms-1">{{ $bom->version }}</span>
            <span class="ms-2 text-muted small">图纸 / 规格书 / 认证资料</span>
        </div>
        <a href="{{ route('bom.show', $bom) }}" class="btn btn-sm btn-outline-secondary">返回 BOM</a>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('bom.attachments.store', $bom) }}" enctype="multipart/form-data" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-3">
                <label class="form-label small">标题</label>
                <input name="title" class="form-control form-control-sm" required maxlength="128" placeholder="如：主板原理图">
            </div>
            <div class="col-md-2">
                <label class="form-label small">分类</label>
                <select name="category" class="form-select form-select-sm">
                    @foreach (\App\Models\Bom\BomAttachment::CATEGORIES as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small">文件（≤20MB）</label>
                <input type="file" name="file" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-3">
                <button class="btn btn-sm btn-primary w-100"><i class="fa-solid fa-upload me-1"></i>上传到文档中心</button>
            </div>
        </form>
        @error('file')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
    </div>
</div>

<div class="card">
    <div class="card-header">已归档文档（{{ $attachments->count() }}）</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr><th>分类</th><th>标题</th><th>文件</th><th class="text-end">大小</th><th>上传人</th><th>时间</th><th class="text-end">操作</th></tr>
            </thead>
            <tbody>
            @forelse ($attachments as $attachment)
                <tr>
                    <td><span class="badge bg-light text-dark border">{{ $attachment->categoryLabel() }}</span></td>
                    <td>{{ $attachment->title }}</td>
                    <td class="small text-truncate" style="max-width:260px">{{ $attachment->original_name }}</td>
                    <td class="text-end small">{{ $attachment->humanSize() }}</td>
                    <td>{{ $attachment->uploader->identity_label ?? '-' }}</td>
                    <td class="small text-muted">{{ $attachment->created_at?->format('Y-m-d H:i') }}</td>
                    <td class="text-end">
                        <div class="d-flex gap-1 justify-content-end">
                            <a href="{{ route('bom.attachments.download', $attachment) }}" class="btn btn-sm btn-outline-primary">下载</a>
                            <form method="POST" action="{{ route('bom.attachments.destroy', [$bom, $attachment]) }}" onsubmit="return confirm('删除该附件？')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">删除</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">还没有上传文档</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
