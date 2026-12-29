@extends('layouts.admin')

@section('title', '反查 '.$material->material_code)

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>反查：{{ $material->material_code }} {{ $material->name }} 被哪些 BOM 使用（{{ $usages->count() }} 处）</span>
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('materials.index') }}">物料列表</a>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr><th>BOM</th><th>成品</th><th>类型</th><th class="text-end">单台用量</th><th>单位</th><th class="text-end">损耗%</th><th>位号</th><th>状态</th></tr>
                </thead>
                <tbody>
                @forelse ($usages as $usage)
                    <tr>
                        <td><a class="font-monospace" href="{{ route('bom.tree', $usage['bom_id']) }}">{{ $usage['bom_code'] }}</a> v{{ $usage['version'] }}</td>
                        <td>{{ $usage['product'] }}</td>
                        <td>{{ $usage['type'] }}</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format($usage['qty'], 4), '0'), '.') }}</td>
                        <td>{{ $usage['unit'] }}</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format($usage['loss_rate'], 2), '0'), '.') }}</td>
                        <td class="small">{{ $usage['designator'] ?: '—' }}</td>
                        <td><span class="badge bg-light text-dark">{{ $usage['status'] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">该物料没有被任何 BOM 使用。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
