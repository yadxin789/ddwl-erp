<?php

namespace App\Support;

/**
 * 物料类型注册表（唯一出口）
 *
 * 类型定义全部来自 config/material-types.php：
 *  - 每个类型一张物料属性表（material_{type}）和一张 BOM 明细表（bom_items_{type}）
 *  - BOM 详情、仓库物料台账、物料建档表单都按同一份字段定义渲染，
 *    保证研发 / 仓储 / 生产看到的是同一套结构。
 */
class MaterialTypeRegistry
{
    /** @var array<string, array>|null */
    private static ?array $types = null;

    /** @return array<string, array> */
    public static function all(): array
    {
        if (self::$types === null) {
            self::$types = config('material-types.types', []);
        }

        return self::$types;
    }

    /** @return array<int, string> 展示顺序 */
    public static function order(): array
    {
        $order = config('material-types.order', array_keys(self::all()));
        $existing = array_keys(self::all());

        return array_values(array_filter($order, fn ($t) => in_array($t, $existing, true)));
    }

    /** @return array<string, array> 按展示顺序 */
    public static function ordered(): array
    {
        $result = [];
        foreach (self::order() as $type) {
            $result[$type] = self::all()[$type];
        }

        return $result;
    }

    public static function has(string $type): bool
    {
        return isset(self::all()[$type]);
    }

    public static function get(string $type): array
    {
        $definition = self::all()[$type] ?? null;
        if ($definition === null) {
            throw new \InvalidArgumentException("未知物料类型：{$type}");
        }

        return $definition;
    }

    public static function label(string $type): string
    {
        return self::all()[$type]['label'] ?? $type;
    }

    public static function icon(string $type): string
    {
        return self::all()[$type]['icon'] ?? 'fa-box';
    }

    public static function materialTable(string $type): string
    {
        return self::get($type)['material_table'];
    }

    public static function bomTable(string $type): string
    {
        return self::get($type)['bom_table'];
    }

    /** @return array<int, array> */
    public static function materialFields(string $type): array
    {
        return self::get($type)['material_fields'] ?? [];
    }

    /** @return array<int, array> */
    public static function lineFields(string $type): array
    {
        return self::get($type)['line_fields'] ?? [];
    }

    /** @return array<int, array> */
    public static function columns(string $type): array
    {
        return self::get($type)['columns'] ?? [];
    }

    /** @return array<int, string> */
    public static function materialFieldKeys(string $type): array
    {
        return array_column(self::materialFields($type), 'key');
    }

    public static function lineFieldKeys(string $type): array
    {
        return array_column(self::lineFields($type), 'key');
    }

    /** 大类编码 → 类型 */
    public static function forCategory(?string $categoryCode): string
    {
        $code = strtoupper(trim((string) $categoryCode));
        $map = config('material-types.categories', []);

        return $map[$code] ?? (string) config('material-types.fallback', 'assembly');
    }

    /** 物料（含大类）→ 类型 */
    public static function forMaterial(?object $material): string
    {
        if ($material === null) {
            return (string) config('material-types.fallback', 'assembly');
        }

        if (! empty($material->material_type) && self::has((string) $material->material_type)) {
            return (string) $material->material_type;
        }

        return self::forCategory($material->category_code ?? null);
    }

    /** @return array<string, string> type => label */
    public static function options(): array
    {
        $options = [];
        foreach (self::ordered() as $type => $definition) {
            $options[$type] = $definition['label'];
        }

        return $options;
    }

    /** @return array<int, string> 该类型允许的物料大类编码 */
    public static function categoriesFor(string $type): array
    {
        $codes = [];
        foreach (config('material-types.categories', []) as $code => $mapped) {
            if ($mapped === $type) {
                $codes[] = $code;
            }
        }

        // 兜底类型允许任意大类
        if ($type === config('material-types.fallback')) {
            return \App\Models\MasterData\MaterialCategory::where('status', 1)
                ->orderBy('sort_order')->pluck('category_code')->all() ?: $codes;
        }

        return $codes;
    }

    /** 字段定义（按 key 取） */
    public static function fieldDefinition(string $type, string $key, string $source = 'material'): ?array
    {
        $fields = $source === 'line' ? self::lineFields($type) : self::materialFields($type);
        foreach ($fields as $field) {
            if ($field['key'] === $key) {
                return $field;
            }
        }

        return null;
    }
}
