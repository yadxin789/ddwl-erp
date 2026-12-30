<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BOM {{ $summary['bom_code'] }} {{ $summary['version'] }}</title>
    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}">
    <style>
        body { font-size: 13px; }
        .table td, .table th { padding: .35rem .45rem; }
        @media print {
            .no-print { display: none !important; }
            @page { size: A4 landscape; margin: 10mm; }
        }
    </style>
</head>
<body class="p-3">
<div class="d-flex justify-content-between align-items-start mb-2">
    <div>
        <h5 class="mb-1">物料清单（BOM）</h5>
        <div class="text-muted small">单号：<span class="font-monospace">{{ $summary['bom_code'] }}</span>　版本：{{ $summary['version'] }}　产品：{{ $summary['product'] }}</div>
    </div>
    <div class="text-end small text-muted">
        <div>生成时间：{{ $summary['generated_at'] }}</div>
        <div>明细行：{{ $summary['item_count'] }}　单套材料成本：{{ number_format($summary['total_cost'], 2) }} 元</div>
        <button class="btn btn-sm btn-outline-primary mt-2 no-print" onclick="window.print()">打印 / 另存为 PDF</button>
    </div>
</div>

<table class="table table-bordered table-sm align-middle">
    <thead class="table-light">
    <tr>
        <th style="width:40px">#</th><th>类型</th><th>物料编码</th><th>物料名称</th><th>规格型号</th>
        <th class="text-end">用量</th><th>单位</th><th class="text-end">损耗率%</th><th class="text-end">单价</th><th class="text-end">金额</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($summary['rows'] as $row)
        <tr>
            <td>{{ $row[0] }}</td>
            <td>{{ $row[1] }}</td>
            <td class="font-monospace">{{ $row[2] }}</td>
            <td>{{ $row[3] }}</td>
            <td class="small">{{ $row[4] }}</td>
            <td class="text-end">{{ $row[5] }}</td>
            <td>{{ $row[6] }}</td>
            <td class="text-end">{{ $row[7] }}</td>
            <td class="text-end">{{ number_format((float) $row[8], 4) }}</td>
            <td class="text-end">{{ number_format((float) $row[9], 2) }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot>
    <tr>
        <th colspan="9" class="text-end">单套材料成本合计</th>
        <th class="text-end">{{ number_format($summary['total_cost'], 2) }}</th>
    </tr>
    </tfoot>
</table>

<div class="row mt-5 small text-muted">
    <div class="col-3">编制：____________</div>
    <div class="col-3">审核：____________</div>
    <div class="col-3">批准：____________</div>
    <div class="col-3">日期：{{ now()->format('Y-m-d') }}</div>
</div>

<script>window.addEventListener('load', function () { window.print(); });</script>
</body>
</html>
