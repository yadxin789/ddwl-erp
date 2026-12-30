@extends('layouts.admin')

@section('title', 'BOM 项目模板')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>BOM 项目模板（共 {{ $templates->total() }} 个）</span>
        <div class="d-flex gap-2">
            @can('bom.template.manage')
                <a href="{{ route('bom.templates.create') }}" class="btn btn-sm btn-primary"><i class="fa-solid fa-plus me-1"></i>从 BOM 生成模板</a>
            @endcan
            <a href="{{ route('bom.index') }}" class="btn btn-sm btn-outline-secondary">BOM 列表</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
            <tr>
                <th>模板编码</th><th>名称</th><th>产品类别</th><th>说明</th>
                <th class="text-end">明细行</th><th>状态</th><th>创建</th><th class="text-end">操作</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($templates as $template)
                <tr>
                    <td class="font-monospace">{{ $template->code }}</td>
                    <td><a href="{{ route('bom.templates.show', $template) }}" class="text-decoration-none">{{ $template->name }}</a></td>
                    <td>{{ $template->product_category ?: '-' }}</td>
                    <td class="small text-muted text-truncate" style="max-width:260px">{{ $template->description ?: '-' }}</td>
                    <td class="text-end">{{ $template->item_count }}</td>
                    <td>
                        <span class="badge {{ $template->is_active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                            {{ $template->is_active ? '启用' : '停用' }}
                        </span>
                    </td>
                    <td class="small text-muted">{{ $template->creator->name ?? '-' }} · {{ $template->created_at?->format('Y-m-d') }}</td>
                    <td class="text-end">
                        <a href="{{ route('bom.templates.show', $template) }}" class="btn btn-sm btn-outline-primary">详情</a>
                        @can('bom.template.manage')
                            <form method="POST" action="{{ route('bom.templates.destroy', $template) }}" class="d-inline"
                                  onsubmit="return confirm('删除模板不会影响已生成的 BOM，确认删除？')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">删除</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-4">暂无模板，先从现有 BOM 抽取一个标准模板</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($templates->hasPages())
        <div class="card-footer">{{ $templates->links() }}</div>
    @endif
</div>
@endsection
