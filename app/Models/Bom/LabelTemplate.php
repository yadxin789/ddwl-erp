<?php

namespace App\Models\Bom;

use Illuminate\Database\Eloquent\Model;

/**
 * 标签模板（尺寸、字段开关、码制），驱动标签设计器与打印。
 */
class LabelTemplate extends Model
{
    protected $table = 'label_templates';

    protected $fillable = [
        'name', 'width_mm', 'height_mm', 'per_row',
        'show_name', 'show_spec', 'show_unit', 'show_date', 'show_lot',
        'code_type', 'qr_content', 'font_size', 'is_default', 'created_by',
    ];

    protected $casts = [
        'width_mm' => 'float',
        'height_mm' => 'float',
        'per_row' => 'int',
        'font_size' => 'int',
        'show_name' => 'bool',
        'show_spec' => 'bool',
        'show_unit' => 'bool',
        'show_date' => 'bool',
        'show_lot' => 'bool',
        'is_default' => 'bool',
    ];

    public const CODE_TYPES = [
        'code39' => 'Code 39 一维码',
        'qr' => '二维码',
        'both' => '一维码 + 二维码',
    ];

    public function codeTypeLabel(): string
    {
        return self::CODE_TYPES[$this->code_type] ?? $this->code_type;
    }

    /** 二维码内容模板：{{code}} / {{name}} / {{spec}} / {{date}} */
    public function qrText(array $vars): string
    {
        $text = (string) ($this->qr_content ?: '{{code}}');
        foreach ($vars as $key => $value) {
            $text = str_replace('{{'.$key.'}}', (string) $value, $text);
        }

        return $text;
    }
}
