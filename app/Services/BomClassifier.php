<?php

namespace App\Services;

use App\Support\BomImport\ImportProfile;
use App\Support\MaterialTypeRegistry;

/**
 * BOM 行 → 物料类型判定
 *
 * 设计软件导出的 BOM 通常整份同类型（电子/结构），混合表则按列和名称判断。
 */
class BomClassifier
{
    /** 大类名称/编码 → 大类编码 */
    private const CATEGORY_HINTS = [
        'EL' => ['电子', '元器件', '电阻', '电容', '电感', '二极管', '三极管', '芯片', 'ic', '连接器', '晶振', '继电器', '保险丝', 'led', 'mos', 'mcu'],
        'ST' => ['结构', '塑胶', '五金', '钣金', '压铸', '螺丝', '外壳', '支架', '铜柱', '散热', '橡胶', '硅胶', '线缆', '弹簧'],
        'PB' => ['pcb', '线路板', '电路板', '印制板', 'fpc', '基板'],
        'PA' => ['包材', '包装', '纸箱', '彩盒', '珍珠棉', '吸塑', '胶袋', '标签', '说明书', '泡棉', '托盘'],
        'WK' => ['辅料', '锡膏', '胶水', '清洗剂', '酒精', '助焊', '劳保', '工装', '治具', '耗材'],
        'SM' => ['半成品', '组件', '模组', '部件'],
        'FG' => ['成品', '整机'],
    ];

    /**
     * @return array{type:string, category:string, reason:string}
     */
    public function classify(array $payload, ImportProfile $profile, ?string $typeHint = null, ?string $name = null): array
    {
        $name = $name ?? ($payload['name'] ?? '');
        $categoryText = trim((string) ($payload['category'] ?? ''));

        if ($typeHint && MaterialTypeRegistry::has($typeHint)) {
            return [
                'type' => $typeHint,
                'category' => $this->categoryFor($typeHint, $categoryText),
                'reason' => '手动指定类型',
            ];
        }

        if ($categoryText !== '') {
            $category = $this->categoryFromText($categoryText);
            if ($category) {
                return [
                    'type' => MaterialTypeRegistry::forCategory($category),
                    'category' => $category,
                    'reason' => "按类型列识别（{$categoryText}）",
                ];
            }
        }

        if ($profile->kind === 'design') {
            return ['type' => 'electronic', 'category' => 'EL', 'reason' => 'EDA 设计 BOM'];
        }

        if ($profile->kind === 'mechanical') {
            return ['type' => 'structural', 'category' => 'ST', 'reason' => '结构设计 BOM'];
        }

        // 混合表：按可用字段与名称关键字判断
        if (! empty($payload['designator']) || ! empty($payload['footprint'])) {
            return ['type' => 'electronic', 'category' => 'EL', 'reason' => '含位号/封装'];
        }
        if (! empty($payload['drawing_no'])) {
            return ['type' => 'structural', 'category' => 'ST', 'reason' => '含图号'];
        }

        $haystack = mb_strtolower($name . ' ' . ($payload['spec'] ?? ''));
        foreach (self::CATEGORY_HINTS as $code => $keywords) {
            foreach ($keywords as $keyword) {
                if ($keyword !== '' && str_contains($haystack, mb_strtolower($keyword))) {
                    return [
                        'type' => MaterialTypeRegistry::forCategory($code),
                        'category' => $code,
                        'reason' => "名称含「{$keyword}」",
                    ];
                }
            }
        }

        return ['type' => 'structural', 'category' => 'ST', 'reason' => '默认结构件'];
    }

    /** 大类文字/编码 → 大类编码 */
    public function categoryFromText(string $text): ?string
    {
        $normalized = strtoupper(trim($text));

        // 直接是编码
        if (preg_match('/^(EL|ST|PB|PA|WK|OP|CH|SM|FG|SP)$/', $normalized)) {
            return $normalized;
        }

        $lower = mb_strtolower($text);
        foreach (self::CATEGORY_HINTS as $code => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($lower, mb_strtolower($keyword))) {
                    return $code;
                }
            }
        }

        return null;
    }

    /** 指定类型时，若类型列给了同类型大类就用它，否则取该类型第一个大类 */
    private function categoryFor(string $type, string $categoryText): string
    {
        $category = $categoryText !== '' ? $this->categoryFromText($categoryText) : null;
        if ($category && MaterialTypeRegistry::forCategory($category) === $type) {
            return $category;
        }

        return MaterialTypeRegistry::categoriesFor($type)[0] ?? 'EL';
    }
}
