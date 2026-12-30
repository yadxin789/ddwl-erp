<?php

namespace App\Services;

use App\Models\Bom\BomHeader;
use App\Support\MaterialTypeRegistry;

/**
 * BOM 导出：Excel（phpspreadsheet 经 maatwebsite/excel）与打印版（浏览器另存 PDF）。
 */
class BomExportService
{
    public function __construct(protected BomSnapshotService $snapshots)
    {
    }

    /** @return array<int, array<int, mixed>> */
    public function rows(BomHeader $bom): array
    {
        $rows = [];
        $i = 0;
        foreach ($this->snapshots->payload($bom) as $row) {
            $i++;
            $rows[] = [
                $i,
                MaterialTypeRegistry::label($row['type']),
                $row['material_code'],
                $row['material_name'],
                (string) ($row['spec'] ?? ''),
                $row['qty'],
                $row['unit'],
                $row['loss_rate'],
                $row['unit_cost'],
                $row['amount'],
            ];
        }

        return $rows;
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        return ['序号', '类型', '物料编码', '物料名称', '规格型号', '用量', '单位', '损耗率(%)', '单价', '金额'];
    }

    /** @return array<string, mixed> */
    public function summary(BomHeader $bom): array
    {
        $rows = $this->rows($bom);
        $total = 0.0;
        foreach ($rows as $row) {
            $total += (float) $row[9];
        }

        return [
            'bom_code' => $bom->bom_code,
            'version' => $bom->version,
            'product' => trim(($bom->product->material_code ?? '').' '.($bom->product->name ?? '')),
            'item_count' => count($rows),
            'total_cost' => round($total, 4),
            'generated_at' => now()->format('Y-m-d H:i'),
            'rows' => $rows,
        ];
    }
}
