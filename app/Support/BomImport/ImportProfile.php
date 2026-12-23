<?php

namespace App\Support\BomImport;

/**
 * 一个设计软件的 BOM 导入配置
 *
 * 用表头签名识别是哪个软件导出的 BOM，并把它的列名映射到内部规范字段。
 */
class ImportProfile
{
    public function __construct(
        public string $key,
        public string $label,
        public string $tool,
        public string $kind,
        public ?string $defaultType,
        public array $columns,
    ) {
    }

    public static function fromConfig(string $key, array $config): self
    {
        return new self(
            $key,
            $config['label'] ?? $key,
            $config['tool'] ?? $key,
            $config['kind'] ?? 'mixed',
            $config['default_type'] ?? null,
            $config['columns'] ?? [],
        );
    }

    /** 规范化表头：小写、去掉空格/标点 */
    public static function normalize(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value));

        return preg_replace('/[^a-z0-9\x{4e00}-\x{9fa5}]+/u', '', $value) ?? '';
    }

    /** 在给定表头中匹配某别名 */
    public function findHeader(array $headers, string $alias): ?string
    {
        $needle = self::normalize($alias);
        if ($needle === '') {
            return null;
        }

        foreach ($headers as $header) {
            $normalized = self::normalize($header);
            if ($normalized === '') {
                continue;
            }
            if ($normalized === $needle) {
                return $header;
            }
            // 允许 "Manufacturer Part Number 1" 这类带序号后缀的表头
            if (str_starts_with($normalized, $needle) && strlen($normalized) - strlen($needle) <= 2) {
                return $header;
            }
        }

        return null;
    }

    /**
     * 表头 → 规范字段映射
     *
     * @param  array<int, string>  $headers
     * @return array{map: array<string,string>, matched: array<int,string>}
     */
    public function mapHeaders(array $headers): array
    {
        $map = [];
        $matched = [];

        foreach ($this->columns as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                $header = $this->findHeader($headers, $alias);
                if ($header !== null) {
                    $map[$canonical] = $header;
                    $matched[] = $canonical;
                    break;
                }
            }
        }

        return ['map' => $map, 'matched' => $matched];
    }

    /** 匹配度评分：关键列权重更高 */
    public function score(array $headers): int
    {
        $keyFields = ['designator', 'mpn', 'footprint', 'qty', 'name', 'material_code', 'drawing_no', 'material'];
        $score = 0;

        foreach ($this->mapHeaders($headers)['matched'] as $canonical) {
            $score += in_array($canonical, $keyFields, true) ? 3 : 1;
        }

        return $score;
    }
}
