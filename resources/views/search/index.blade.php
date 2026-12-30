@extends('layouts.admin')

@section('title', '全局搜索')

@section('content')
<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>全局搜索</span>
        <span class="text-muted small">快捷键 Ctrl / ⌘ + K 可随时唤起</span>
    </div>
    <div class="card-body">
        <form method="GET" class="d-flex gap-2">
            <input name="q" value="{{ $q }}" class="form-control" placeholder="物料编码 / 名称、BOM 单号、供应商、客户、销售订单、采购订单、生产工单" autofocus>
            <button class="btn btn-primary px-4">搜索</button>
        </form>
    </div>
</div>

@if ($q !== '')
    <div class="text-muted small mb-2">关键词「{{ $q }}」共命中 {{ $total }} 条</div>
@endif

@forelse ($groups as $group)
    <div class="card mb-3">
        <div class="card-header d-flex align-items-center gap-2">
            <i class="fa-solid {{ $group['icon'] }} text-primary"></i>
            <span>{{ $group['label'] }}</span>
            <span class="badge bg-light text-dark border">{{ count($group['items']) }}</span>
        </div>
        <div class="list-group list-group-flush">
            @foreach ($group['items'] as $item)
                <div class="list-group-item d-flex justify-content-between align-items-center">
                    <div>
                        <div class="fw-semibold">{{ $item['title'] }}</div>
                        <div class="text-muted small">{{ $item['subtitle'] }}</div>
                    </div>
                    @if ($item['url'])
                        <a href="{{ $item['url'] }}" class="btn btn-sm btn-outline-primary">打开</a>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@empty
    @if ($q !== '')
        <div class="alert alert-light border text-center text-muted">没有匹配结果，试试物料编码、BOM 单号或订单号。</div>
    @endif
@endforelse
@endsection
