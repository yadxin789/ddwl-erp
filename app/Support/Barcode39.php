<?php

namespace App\Support;

/**
 * Code 39 条码生成（纯 PHP → 内联 SVG，离线可用，不引 CDN）。
 *
 * 用法：Barcode39::svg('RM01-0001', height: 56, module: 2)
 * 宽窄比 3:1，字符间 1 个窄空，起止符 *，适合物料标签与扫码枪识读。
 */
class Barcode39
{
    /** 每个字符 9 个元素（条空交替），w = 宽，n = 窄 */
    private const PATTERNS = [
        '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn',
        '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw',
        '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn',
        'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw', 'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw',
        'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn', 'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn',
        'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn', 'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww',
        'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww', 'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn',
        'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn', 'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn',
        'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw', 'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw',
        'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn',
        '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn',
        '$' => 'nwnwnwnnn', '/' => 'nwnwnnnwn', '+' => 'nwnnnwnwn', '%' => 'nnnwnwnwn',
        '*' => 'nwnnwnwnn',
    ];

    public static function svg(string $text, int $height = 56, float $module = 2, bool $showText = true): string
    {
        $clean = self::sanitize($text);
        $chars = str_split('*'.$clean.'*');

        $rects = [];
        $x = 0.0;
        foreach ($chars as $char) {
            $pattern = self::PATTERNS[$char] ?? self::PATTERNS['-'];
            foreach (str_split($pattern) as $i => $element) {
                $units = $element === 'w' ? 3 : 1;
                if ($i % 2 === 0) { // 条
                    $rects[] = sprintf(
                        '<rect x="%.2f" y="0" width="%.2f" height="%d" fill="#000"/>',
                        $x, $units * $module, $height
                    );
                }
                $x += $units * $module;
            }
            $x += $module; // 字符间隔
        }

        $width = $x;
        $textHeight = $showText ? 16 : 0;
        $totalHeight = $height + $textHeight;
        $label = $showText
            ? sprintf(
                '<text x="%.2f" y="%d" font-family="monospace" font-size="13" text-anchor="middle" fill="#000">%s</text>',
                $width / 2, $height + 13, htmlspecialchars($clean, ENT_QUOTES)
            )
            : '';

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%.0f" height="%d" viewBox="0 0 %.2f %d">%s%s</svg>',
            $width, $totalHeight, $width, $totalHeight, implode('', $rects), $label
        );
    }

    /** 过滤 Code 39 不支持字符并转大写 */
    public static function sanitize(string $text): string
    {
        $text = strtoupper(trim($text));
        $allowed = implode('', array_keys(self::PATTERNS));
        $out = '';
        foreach (str_split($text) as $char) {
            if ($char !== '*' && str_contains($allowed, $char)) {
                $out .= $char;
            }
        }

        return $out !== '' ? $out : 'EMPTY';
    }
}
