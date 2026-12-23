<?php

namespace App\Support;

/**
 * BOM / 物料台账单元格取值
 *
 * 列定义里 source 决定取值位置：
 *   core     → 明细行通用列或物料公共列
 *   material → 物料类型属性（BomStructureService 里以 attr_ 前缀联表）
 *   line     → 明细行自身字段
 */
class BomRowPresenter
{
    /** 通用列别名映射 */
    private const CORE_ALIAS = [
        'name' => 'material_name',
        'spec' => 'material_spec',
        'unit' => 'unit',
        'material_code' => 'material_code',
        'qty' => 'qty',
        'loss_rate' => 'loss_rate',
        'remark' => 'remark',
        'material_type' => 'material_type',
    ];

    public static function raw(array $row, array $column): mixed
    {
        $source = $column['source'] ?? 'core';
        $key = $column['key'];

        return match ($source) {
            'material' => $row['attr_'.$key] ?? null,
            'line' => $row[$key] ?? null,
            default => $row[self::CORE_ALIAS[$key] ?? $key] ?? null,
        };
    }

    public static function cell(array $row, array $column): string
    {
        $value = self::raw($row, $column);

        if ($value === null || $value === '') {
            return '-';
        }

        // select 字段显示中文选项
        if (($column['source'] ?? '') === 'material') {
            $options = MaterialTypeRegistry::fieldDefinition(
                (string) ($row['type'] ?? ''),
                (string) $column['key'],
                'material'
            )['options'] ?? [];
            if ($options && isset($options[$value])) {
                return (string) $options[$value];
            }
        }

        if (($column['source'] ?? '') === 'line') {
            $options = MaterialTypeRegistry::fieldDefinition(
                (string) ($row['type'] ?? ''),
                (string) $column['key'],
                'line'
            )['options'] ?? [];
            if ($options && isset($options[$value])) {
                return (string) $options[$value];
            }
        }

        if (is_numeric($value) && str_contains((string) $column['key'], 'qty')) {
            return rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
        }

        return (string) $value;
    }
}
