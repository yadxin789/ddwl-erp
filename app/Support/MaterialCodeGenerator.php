<?php

namespace App\Support;

use App\Models\System\NumberSequence;
use Illuminate\Support\Facades\DB;

/**
 * 物料编码自动生成器（电子制造业层次码）
 *
 * 格式：10 位纯数字
 *       [大类 2][中类 2][流水 6]
 *       例：0101000001 → 01 电子元器件 / 01 电阻器 / 第 1 个料号
 *
 * 规则见 config/material-coding.php：
 *  - 纯数字定长，无分隔符，扫码枪与 Excel 友好；
 *  - 只编到大类+中类，阻值/封装/材质等规格一律放主数据，避免属性变更换码；
 *  - 流水按"大类+中类"独立递增，取号走 number_sequences 行锁，并自愈到库内最大流水；
 *  - 编码一经生成永不修改，停用只改 status。
 */
class MaterialCodeGenerator
{
    /**
     * @param  string  $categoryCode  大类编码（EL/ST/PB/…）
     * @param  string|null  $subcategoryCode  中类编码（EL-R/ST-CS/…），为空则落在"未细分" 00
     */
    public static function generate(string $categoryCode, ?string $subcategoryCode = null): string
    {
        $prefix = self::prefix($categoryCode, $subcategoryCode);
        $serialLength = (int) config('material-coding.serial_length', 6);

        return DB::transaction(function () use ($prefix, $serialLength) {
            $ruleCode = 'material_code:' . $prefix;

            /** @var NumberSequence $seq */
            $seq = NumberSequence::firstOrCreate(
                ['rule_code' => $ruleCode],
                [
                    'prefix' => $prefix,
                    'date_format' => null,
                    'seq_length' => $serialLength,
                    'current_seq' => 0,
                    'status' => 1,
                    'description' => '物料编码流水（' . $prefix . '）',
                ]
            );

            $seq = NumberSequence::whereKey($seq->getKey())->lockForUpdate()->first();

            $reservedFrom = (int) config('material-coding.reserved_serial_from', 900000);
            $current = (int) $seq->current_seq;

            // 自愈：历史数据可能是人工/导入/旧规则写入的编码，序号表没跟上，
            // 这里取"序号表"与"库内同前缀最大流水号"的较大者，避免撞码。
            // 保留号段（如验收剧本固定料号）不参与计算，否则新料号会被推到 900000+。
            $existingMax = self::maxExistingSerial($prefix, $reservedFrom);
            $next = max($current, $existingMax) + 1;

            // 序号表若曾被保留号段污染，回落到正常区间继续发号
            if ($next >= $reservedFrom) {
                $next = $existingMax + 1;
            }

            $seq->update(['current_seq' => $next, 'seq_length' => $serialLength]);

            return $prefix . str_pad((string) $next, $serialLength, '0', STR_PAD_LEFT);
        });
    }

    /** 编码前缀（大类码 + 中类码，共 4 位） */
    public static function prefix(string $categoryCode, ?string $subcategoryCode = null): string
    {
        $category = strtoupper(trim($categoryCode));
        $categoryMap = (array) config('material-coding.category_codes', []);

        if (! isset($categoryMap[$category])) {
            throw new \InvalidArgumentException("未知物料大类编码：{$category}，请先在 config/material-coding.php 登记");
        }

        $subCode = self::subcategoryCode($subcategoryCode);

        return $categoryMap[$category] . $subCode;
    }

    /** 中类数字码；未登记或为空时返回占位码 00 */
    public static function subcategoryCode(?string $subcategoryCode): string
    {
        $code = strtoupper(trim((string) $subcategoryCode));
        if ($code === '') {
            return (string) config('material-coding.unknown_subcategory', '00');
        }

        $map = (array) config('material-coding.subcategory_codes', []);

        return $map[$code] ?? (string) config('material-coding.unknown_subcategory', '00');
    }

    /** 判断是否为现行规则编码（10 位纯数字） */
    public static function matchesCurrentRule(?string $code): bool
    {
        $length = (int) config('material-coding.total_length', 10);

        return is_string($code) && preg_match('/^\d{' . $length . '}$/', $code) === 1;
    }

    /** 库内同前缀的最大流水号（忽略保留号段） */
    private static function maxExistingSerial(string $prefix, int $reservedFrom = 900000): int
    {
        $length = (int) config('material-coding.total_length', 10);

        $max = 0;
        $codes = DB::table('materials')
            ->where('material_code', 'like', $prefix . '%')
            ->pluck('material_code');

        foreach ($codes as $code) {
            $code = (string) $code;
            if (strlen($code) !== $length) {
                continue;
            }
            $suffix = substr($code, strlen($prefix));
            if ($suffix === '' || ! ctype_digit($suffix)) {
                continue;
            }
            $serial = (int) $suffix;
            if ($serial >= $reservedFrom) {
                continue; // 保留号段不参与自动发码
            }
            $max = max($max, $serial);
        }

        return $max;
    }
}
