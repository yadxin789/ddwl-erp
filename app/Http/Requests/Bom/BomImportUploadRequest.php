<?php

namespace App\Http\Requests\Bom;

use Illuminate\Foundation\Http\FormRequest;

class BomImportUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:20480'],
            'product_material_id' => ['required', 'exists:materials,id'],
            'profile_key' => ['nullable', 'string', 'max:30'],
            'type_hint' => ['nullable', 'string', 'max:20'],
            'mpn_column' => ['nullable', 'string', 'max:64'],
            'qty_column' => ['nullable', 'string', 'max:64'],
            'name_column' => ['nullable', 'string', 'max:64'],
            'spec_column' => ['nullable', 'string', 'max:64'],
            'refdes_column' => ['nullable', 'string', 'max:64'],
            'manufacturer_column' => ['nullable', 'string', 'max:64'],
            'material_code_column' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => '请选择 BOM Excel 文件',
            'file.max' => '文件不能超过 20MB',
            'product_material_id.required' => '请选择目标成品料号',
        ];
    }
}
