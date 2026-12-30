<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * 二维码（SVG，纯 PHP，无 GD 依赖）。
 */
class QrCode
{
    public static function svg(string $text, int $size = 120, int $margin = 0): string
    {
        $text = trim($text) !== '' ? $text : 'EMPTY';

        try {
            $renderer = new ImageRenderer(new RendererStyle($size, $margin), new SvgImageBackEnd());
            $svg = (new Writer($renderer))->writeString($text);
        } catch (\Throwable) {
            return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$size.'" height="'.$size.'"></svg>';
        }

        // BaconQrCode 输出的 svg 带 xml 声明与固定宽高，去掉声明便于内联
        $svg = preg_replace('/<\?xml.*?\?>/s', '', $svg);

        return trim((string) $svg);
    }
}
