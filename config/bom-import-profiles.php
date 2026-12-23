<?php

/*
|--------------------------------------------------------------------------
| 设计软件 BOM 导入配置
|--------------------------------------------------------------------------
| design     —— 电子设计（EDA）：默认整份 BOM 都是电子料
| mechanical —— 结构设计（CAD）：默认整份 BOM 都是结构件
| mixed      —— 混合表（ERP/Excel 手填）：按列/关键字逐行判断类型
|
| columns：规范化字段 => 可能的表头别名（不区分大小写、空格、标点、后缀数字）
*/
return [

    'altium' => [
        'label' => 'Altium Designer',
        'tool' => 'Altium Designer',
        'kind' => 'design',
        'default_type' => 'electronic',
        'columns' => [
            'designator' => ['Designator', 'Designator List', 'RefDes'],
            'name' => ['Comment', 'Value'],
            'spec' => ['Description', 'LibRef'],
            'footprint' => ['Footprint', 'Footprint Ref', 'Current Footprint'],
            'qty' => ['Quantity', 'Qty'],
            'mpn' => ['Manufacturer Part Number 1', 'Manufacturer Part Number', 'MPN', 'Part Number'],
            'manufacturer' => ['Manufacturer 1', 'Manufacturer'],
            'supplier' => ['Supplier 1', 'Supplier'],
            'unit_price' => ['Supplier Price 1', 'Price'],
            'category' => ['Category', 'Component Type'],
            'remark' => ['Note', 'Notes', 'Comment Note'],
        ],
    ],

    'kicad' => [
        'label' => 'KiCad',
        'tool' => 'KiCad',
        'kind' => 'design',
        'default_type' => 'electronic',
        'columns' => [
            'designator' => ['Reference', 'References', 'Ref'],
            'name' => ['Value', 'Comment'],
            'spec' => ['Description', 'Desc'],
            'footprint' => ['Footprint'],
            'qty' => ['Quantity', 'Qty', 'Count'],
            'mpn' => ['MPN', 'Manufacturer Part Number', 'Part Number', 'LCSC'],
            'manufacturer' => ['Manufacturer'],
            'supplier' => ['Supplier', 'Vendor'],
            'datasheet' => ['Datasheet'],
            'category' => ['Category'],
        ],
    ],

    'orcad' => [
        'label' => 'OrCAD / Allegro',
        'tool' => 'OrCAD',
        'kind' => 'design',
        'default_type' => 'electronic',
        'columns' => [
            'designator' => ['Reference', 'RefDes', 'Reference Designator'],
            'name' => ['Value', 'Part Value', 'Comment'],
            'spec' => ['Description', 'Part Description'],
            'footprint' => ['PCB Footprint', 'Footprint'],
            'qty' => ['Quantity', 'Qty'],
            'mpn' => ['Part Number', 'MPN', 'Manufacturer Part Number'],
            'manufacturer' => ['Manufacturer'],
            'category' => ['Part Type', 'Category'],
        ],
    ],

    'pads' => [
        'label' => 'PADS',
        'tool' => 'PADS',
        'kind' => 'design',
        'default_type' => 'electronic',
        'columns' => [
            'designator' => ['Reference', 'RefDes'],
            'name' => ['Part Type', 'Value', 'Comment'],
            'spec' => ['Description'],
            'footprint' => ['PCB Decal', 'Footprint'],
            'qty' => ['Qty', 'Quantity'],
            'mpn' => ['Part Number', 'MPN'],
            'manufacturer' => ['Manufacturer'],
        ],
    ],

    'easyeda' => [
        'label' => '立创 EDA / 嘉立创',
        'tool' => '立创EDA',
        'kind' => 'design',
        'default_type' => 'electronic',
        'columns' => [
            'designator' => ['位号', 'Designator', 'Ref'],
            'name' => ['名称', 'Value', '器件名称'],
            'spec' => ['描述', '规格', 'Description'],
            'footprint' => ['封装', 'Footprint'],
            'qty' => ['数量', 'Quantity', 'Qty'],
            'mpn' => ['制造商编号', '制造商料号', 'MPN', '商品编号', 'Supplier Part'],
            'manufacturer' => ['制造商', 'Manufacturer', '品牌', 'Brand'],
            'supplier' => ['供应商', 'Supplier'],
            'unit_price' => ['单价', '价格', 'Price'],
            'category' => ['器件类型', '分类', 'Category'],
        ],
    ],

    'solidworks' => [
        'label' => 'SolidWorks / ProE / UG',
        'tool' => 'SolidWorks',
        'kind' => 'mechanical',
        'default_type' => 'structural',
        'columns' => [
            'designator' => ['Item No', 'Item', '序号'],
            'material_code' => ['Part Number', 'PART NUMBER', '零件号', '图号'],
            'name' => ['Description', 'DESCRIPTION', '名称', '零件名称'],
            'spec' => ['Specification', '规格', 'Material Description'],
            'qty' => ['Qty', 'QTY', 'Quantity', '数量'],
            'material' => ['Material', 'MATERIAL', '材质'],
            'surface' => ['Finish', 'Surface Treatment', '表面处理'],
            'process' => ['Process', '工艺'],
            'weight' => ['Mass', 'Weight', '单重'],
            'dimensions' => ['Bounding Box', 'Size', '尺寸'],
            'tolerance' => ['Tolerance', '公差'],
            'drawing_no' => ['Drawing No', 'DRAWING NO', 'Drawing Number', '图号'],
            'revision' => ['Revision', 'REV', '版本'],
            'remark' => ['Note', 'Remark', '备注'],
        ],
    ],

    'generic' => [
        'label' => '通用 Excel（自动识别列）',
        'tool' => 'Excel',
        'kind' => 'mixed',
        'default_type' => null,
        'columns' => [
            'material_code' => ['物料编码', '料号', '物料号', 'Part Number', 'P/N', 'Item Code'],
            'name' => ['名称', '物料名称', '品名', 'Name', 'Description', 'Comment'],
            'spec' => ['规格', '规格型号', '型号', 'Spec', 'Specification', 'Model'],
            'qty' => ['数量', '用量', 'Qty', 'Quantity', 'QTY'],
            'unit' => ['单位', 'Unit', 'UOM'],
            'mpn' => ['MPN', '制造商料号', 'Manufacturer Part Number'],
            'manufacturer' => ['制造商', 'Manufacturer', '品牌', 'Brand'],
            'designator' => ['位号', 'Designator', 'RefDes', 'Reference'],
            'footprint' => ['封装', 'Footprint', 'Package'],
            'drawing_no' => ['图号', 'Drawing No', 'Drawing Number'],
            'material' => ['材质', 'Material'],
            'surface' => ['表面处理', 'Surface', 'Finish'],
            'process' => ['工艺', 'Process'],
            'print_content' => ['印刷内容', 'Print'],
            'category' => ['物料类型', '类型', '分类', 'Category', 'Type'],
            'remark' => ['备注', 'Remark', 'Note'],
        ],
    ],
];
