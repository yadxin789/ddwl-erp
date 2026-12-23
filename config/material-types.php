<?php

/*
|--------------------------------------------------------------------------
| 物料类型注册表（BOM / 仓库 / 物料主数据共用）
|--------------------------------------------------------------------------
| 一个电子产品的 BOM 并不是一张表能装下的：电子料的位号/封装、结构件的
| 图号/材质/表面处理、包材的印刷内容……字段完全不同。因此按物料类型
| 各建一张 BOM 明细表 + 一张物料属性表，用"产品编码 + BOM 编码"关联。
|
| 数据结构：
|   materials                  物料主数据（公共字段，全公司唯一料号）
|   material_{type}            类型属性表，1:1 挂在 materials.id 上
|   bom_items_{type}           该类型的 BOM 明细表，属于 bom_headers
|   inventory_stock            库存，material_id 指向同一 materials.id
|
| 字段说明：
|   key      字段名（属性表 / 明细表列名）
|   label    表头文字
|   type     text / number / int / select / textarea / date
|   source   material=物料属性表字段；line=BOM 明细表字段；core=通用列
|   options  select 选项
|   width    表格列宽
*/
return [

    'order' => ['electronic', 'structural', 'pcb', 'packaging', 'consumable', 'assembly'],

    'categories' => [
        'EL' => 'electronic',
        'ST' => 'structural',
        'PB' => 'pcb',
        'PA' => 'packaging',
        'WK' => 'consumable',
        'OP' => 'consumable',
        'CH' => 'consumable',
        'SM' => 'assembly',
        'FG' => 'assembly',
        'SP' => 'assembly',
    ],

    /** 未知大类兜底（不丢行，仍可在 BOM 中维护） */
    'fallback' => 'assembly',

    'types' => [

        'electronic' => [
            'label' => '电子料',
            'short' => '电子',
            'icon' => 'fa-microchip',
            'major' => ['EL'],
            'description' => 'PCB 贴装/插件物料：位号、封装、MPN、贴装面，可直接导入 Altium / KiCad / OrCAD / PADS / 立创 EDA 导出的 BOM',
            'material_table' => 'material_electronics',
            'bom_table' => 'bom_items_electronic',
            'material_fields' => [
                ['key' => 'mpn', 'label' => '制造商料号 MPN', 'type' => 'text', 'width' => 160],
                ['key' => 'manufacturer', 'label' => '制造商', 'type' => 'text', 'width' => 120],
                ['key' => 'footprint', 'label' => '封装 Footprint', 'type' => 'text', 'width' => 110],
                ['key' => 'value', 'label' => '名称/值 Comment', 'type' => 'text', 'width' => 140],
                ['key' => 'device_type', 'label' => '器件类型', 'type' => 'text', 'width' => 110],
                ['key' => 'mount_type', 'label' => '贴装方式', 'type' => 'select', 'width' => 100, 'options' => [
                    'SMT' => 'SMT 贴片', 'DIP' => 'DIP 插件', 'HAND' => '手焊', 'ASSEMBLY' => '整机组装',
                ]],
                ['key' => 'tolerance', 'label' => '精度/公差', 'type' => 'text', 'width' => 100],
                ['key' => 'rated_voltage', 'label' => '额定电压', 'type' => 'text', 'width' => 100],
                ['key' => 'rated_current', 'label' => '额定电流', 'type' => 'text', 'width' => 100],
                ['key' => 'power_rating', 'label' => '额定功率', 'type' => 'text', 'width' => 100],
                ['key' => 'operating_temp', 'label' => '工作温度', 'type' => 'text', 'width' => 110],
                ['key' => 'datasheet', 'label' => '数据手册', 'type' => 'text', 'width' => 180],
                ['key' => 'supplier_part_no', 'label' => '供应商料号', 'type' => 'text', 'width' => 130],
            ],
            'line_fields' => [
                ['key' => 'designator', 'label' => '位号', 'type' => 'text', 'width' => 150],
                ['key' => 'side', 'label' => '装配面', 'type' => 'select', 'width' => 90, 'options' => ['TOP' => 'Top 面', 'BOTTOM' => 'Bottom 面']],
                ['key' => 'mount_type', 'label' => '贴装方式', 'type' => 'select', 'width' => 96, 'options' => [
                    'SMT' => 'SMT', 'DIP' => 'DIP', 'HAND' => '手焊', 'ASSEMBLY' => '组装',
                ]],
                ['key' => 'source_tool', 'label' => '来源工具', 'type' => 'text', 'width' => 110],
            ],
            'columns' => [
                ['key' => 'designator', 'label' => '位号', 'source' => 'line', 'width' => 140],
                ['key' => 'material_code', 'label' => '物料编码', 'source' => 'core', 'width' => 110],
                ['key' => 'value', 'label' => '名称/值', 'source' => 'material', 'width' => 140],
                ['key' => 'spec', 'label' => '规格描述', 'source' => 'core', 'width' => 170],
                ['key' => 'footprint', 'label' => '封装', 'source' => 'material', 'width' => 100],
                ['key' => 'qty', 'label' => '数量', 'source' => 'line', 'width' => 70],
                ['key' => 'unit', 'label' => '单位', 'source' => 'line', 'width' => 60],
                ['key' => 'mount_type', 'label' => '贴装', 'source' => 'line', 'width' => 80],
                ['key' => 'side', 'label' => '装配面', 'source' => 'line', 'width' => 80],
                ['key' => 'manufacturer', 'label' => '制造商', 'source' => 'material', 'width' => 110],
                ['key' => 'mpn', 'label' => 'MPN', 'source' => 'material', 'width' => 150],
                ['key' => 'loss_rate', 'label' => '损耗%', 'source' => 'line', 'width' => 70],
                ['key' => 'remark', 'label' => '备注', 'source' => 'line', 'width' => 140],
            ],
        ],

        'structural' => [
            'label' => '结构件',
            'short' => '结构',
            'icon' => 'fa-cube',
            'major' => ['ST'],
            'description' => '塑胶件 / 五金件 / 压铸件：图号、材质、表面处理、模具号、单重、尺寸、公差，可直接导入 SolidWorks / ProE / UG 导出的结构 BOM',
            'material_table' => 'material_structural',
            'bom_table' => 'bom_items_structural',
            'material_fields' => [
                ['key' => 'drawing_no', 'label' => '图号', 'type' => 'text', 'width' => 130],
                ['key' => 'revision', 'label' => '图纸版本', 'type' => 'text', 'width' => 90],
                ['key' => 'material', 'label' => '材质', 'type' => 'text', 'width' => 120],
                ['key' => 'surface', 'label' => '表面处理', 'type' => 'select', 'width' => 110, 'options' => [
                    '晒纹' => '晒纹', '高光' => '高光', '喷油' => '喷油', '电镀' => '电镀', '丝印' => '丝印',
                    '镀锌' => '镀锌', '镀镍' => '镀镍', '阳极氧化' => '阳极氧化', '喷粉' => '喷粉', '无' => '无',
                ]],
                ['key' => 'process', 'label' => '加工工艺', 'type' => 'select', 'width' => 100, 'options' => [
                    '注塑' => '注塑', '冲压' => '冲压', 'CNC' => 'CNC', '压铸' => '压铸', '折弯' => '折弯', '车削' => '车削', '其他' => '其他',
                ]],
                ['key' => 'color', 'label' => '颜色', 'type' => 'text', 'width' => 90],
                ['key' => 'mold_no', 'label' => '模具号', 'type' => 'text', 'width' => 110],
                ['key' => 'cavity', 'label' => '穴数', 'type' => 'int', 'width' => 70],
                ['key' => 'weight_g', 'label' => '单重(g)', 'type' => 'number', 'width' => 90],
                ['key' => 'dimensions', 'label' => '外形尺寸', 'type' => 'text', 'width' => 140],
                ['key' => 'tolerance', 'label' => '公差', 'type' => 'text', 'width' => 100],
            ],
            'line_fields' => [
                ['key' => 'assemble_position', 'label' => '装配位置', 'type' => 'text', 'width' => 130],
                ['key' => 'drawing_rev', 'label' => '图纸版本(行)', 'type' => 'text', 'width' => 100],
            ],
            'columns' => [
                ['key' => 'material_code', 'label' => '物料编码', 'source' => 'core', 'width' => 110],
                ['key' => 'name', 'label' => '名称', 'source' => 'core', 'width' => 150],
                ['key' => 'spec', 'label' => '描述', 'source' => 'core', 'width' => 180],
                ['key' => 'drawing_no', 'label' => '图号', 'source' => 'material', 'width' => 120],
                ['key' => 'revision', 'label' => '版本', 'source' => 'material', 'width' => 70],
                ['key' => 'material', 'label' => '材质', 'source' => 'material', 'width' => 110],
                ['key' => 'surface', 'label' => '表面处理', 'source' => 'material', 'width' => 100],
                ['key' => 'process', 'label' => '工艺', 'source' => 'material', 'width' => 90],
                ['key' => 'mold_no', 'label' => '模具号', 'source' => 'material', 'width' => 100],
                ['key' => 'cavity', 'label' => '穴数', 'source' => 'material', 'width' => 70],
                ['key' => 'weight_g', 'label' => '单重(g)', 'source' => 'material', 'width' => 85],
                ['key' => 'dimensions', 'label' => '尺寸', 'source' => 'material', 'width' => 120],
                ['key' => 'qty', 'label' => '数量', 'source' => 'line', 'width' => 70],
                ['key' => 'unit', 'label' => '单位', 'source' => 'line', 'width' => 60],
                ['key' => 'assemble_position', 'label' => '装配位置', 'source' => 'line', 'width' => 110],
                ['key' => 'loss_rate', 'label' => '损耗%', 'source' => 'line', 'width' => 70],
                ['key' => 'remark', 'label' => '备注', 'source' => 'line', 'width' => 130],
            ],
        ],

        'pcb' => [
            'label' => '电路板',
            'short' => 'PCB',
            'icon' => 'fa-layer-group',
            'major' => ['PB'],
            'description' => '裸板 PCB / FPC：层数、板厚、铜厚、板材、表面处理、拼板信息',
            'material_table' => 'material_pcb',
            'bom_table' => 'bom_items_pcb',
            'material_fields' => [
                ['key' => 'layers', 'label' => '层数', 'type' => 'int', 'width' => 70],
                ['key' => 'board_thickness', 'label' => '板厚(mm)', 'type' => 'number', 'width' => 90],
                ['key' => 'copper_thickness', 'label' => '铜厚', 'type' => 'text', 'width' => 90],
                ['key' => 'base_material', 'label' => '板材', 'type' => 'text', 'width' => 100],
                ['key' => 'surface_finish', 'label' => '表面处理', 'type' => 'select', 'width' => 110, 'options' => [
                    'HASL' => 'HASL 喷锡', 'ENIG' => 'ENIG 沉金', 'OSP' => 'OSP', 'IMMERSION_SILVER' => '沉银', '无' => '无',
                ]],
                ['key' => 'board_size', 'label' => '板尺寸', 'type' => 'text', 'width' => 120],
                ['key' => 'solder_mask_color', 'label' => '阻焊颜色', 'type' => 'text', 'width' => 90],
                ['key' => 'min_trace', 'label' => '最小线宽/间距', 'type' => 'text', 'width' => 120],
                ['key' => 'impedance_control', 'label' => '阻抗控制', 'type' => 'text', 'width' => 110],
            ],
            'line_fields' => [
                ['key' => 'panel_position', 'label' => '拼板位置', 'type' => 'text', 'width' => 120],
                ['key' => 'panel_qty', 'label' => '拼版数', 'type' => 'int', 'width' => 80],
            ],
            'columns' => [
                ['key' => 'material_code', 'label' => '物料编码', 'source' => 'core', 'width' => 110],
                ['key' => 'name', 'label' => '名称', 'source' => 'core', 'width' => 140],
                ['key' => 'spec', 'label' => '规格', 'source' => 'core', 'width' => 150],
                ['key' => 'layers', 'label' => '层数', 'source' => 'material', 'width' => 70],
                ['key' => 'board_thickness', 'label' => '板厚', 'source' => 'material', 'width' => 80],
                ['key' => 'surface_finish', 'label' => '表面处理', 'source' => 'material', 'width' => 100],
                ['key' => 'board_size', 'label' => '板尺寸', 'source' => 'material', 'width' => 110],
                ['key' => 'panel_qty', 'label' => '拼版数', 'source' => 'line', 'width' => 80],
                ['key' => 'qty', 'label' => '数量', 'source' => 'line', 'width' => 70],
                ['key' => 'unit', 'label' => '单位', 'source' => 'line', 'width' => 60],
                ['key' => 'remark', 'label' => '备注', 'source' => 'line', 'width' => 140],
            ],
        ],

        'packaging' => [
            'label' => '包材',
            'short' => '包装',
            'icon' => 'fa-box',
            'major' => ['PA'],
            'description' => '纸箱、彩盒、珍珠棉、吸塑、标签：材质、尺寸、印刷内容、包装层级',
            'material_table' => 'material_packaging',
            'bom_table' => 'bom_items_packaging',
            'material_fields' => [
                ['key' => 'material', 'label' => '材质', 'type' => 'select', 'width' => 120, 'options' => [
                    '瓦楞纸箱' => '瓦楞纸箱', '彩盒' => '彩盒', '珍珠棉' => '珍珠棉', 'PE袋' => 'PE袋',
                    '吸塑' => '吸塑', '胶袋' => '胶袋', '标签' => '标签', '其他' => '其他',
                ]],
                ['key' => 'dimensions', 'label' => '规格/尺寸', 'type' => 'text', 'width' => 140],
                ['key' => 'print_content', 'label' => '印刷内容', 'type' => 'text', 'width' => 170],
                ['key' => 'weight_g', 'label' => '单重(g)', 'type' => 'number', 'width' => 85],
                ['key' => 'capacity', 'label' => '装箱数', 'type' => 'text', 'width' => 90],
            ],
            'line_fields' => [
                ['key' => 'pack_level', 'label' => '包装层级', 'type' => 'select', 'width' => 100, 'options' => [
                    'INNER' => '内包装', 'OUTER' => '外箱', 'PALLET' => '托盘', 'LABEL' => '标签', 'ACCESSORY' => '附件',
                ]],
            ],
            'columns' => [
                ['key' => 'material_code', 'label' => '物料编码', 'source' => 'core', 'width' => 110],
                ['key' => 'name', 'label' => '名称', 'source' => 'core', 'width' => 140],
                ['key' => 'spec', 'label' => '规格', 'source' => 'core', 'width' => 150],
                ['key' => 'material', 'label' => '材质', 'source' => 'material', 'width' => 100],
                ['key' => 'dimensions', 'label' => '尺寸', 'source' => 'material', 'width' => 120],
                ['key' => 'print_content', 'label' => '印刷内容', 'source' => 'material', 'width' => 150],
                ['key' => 'pack_level', 'label' => '层级', 'source' => 'line', 'width' => 90],
                ['key' => 'qty', 'label' => '数量', 'source' => 'line', 'width' => 70],
                ['key' => 'unit', 'label' => '单位', 'source' => 'line', 'width' => 60],
                ['key' => 'remark', 'label' => '备注', 'source' => 'line', 'width' => 130],
            ],
        ],

        'consumable' => [
            'label' => '辅料',
            'short' => '辅料',
            'icon' => 'fa-flask',
            'major' => ['WK', 'OP', 'CH'],
            'description' => '锡膏、胶水、清洗剂、工装治具、劳保耗材：品牌、型号、保质期、危化等级',
            'material_table' => 'material_consumable',
            'bom_table' => 'bom_items_consumable',
            'material_fields' => [
                ['key' => 'brand', 'label' => '品牌', 'type' => 'text', 'width' => 110],
                ['key' => 'model', 'label' => '型号', 'type' => 'text', 'width' => 120],
                ['key' => 'shelf_life', 'label' => '保质期', 'type' => 'text', 'width' => 90],
                ['key' => 'hazard_class', 'label' => '危化等级', 'type' => 'text', 'width' => 90],
                ['key' => 'msds_no', 'label' => 'MSDS 编号', 'type' => 'text', 'width' => 110],
            ],
            'line_fields' => [
                ['key' => 'process_step', 'label' => '使用工序', 'type' => 'text', 'width' => 110],
            ],
            'columns' => [
                ['key' => 'material_code', 'label' => '物料编码', 'source' => 'core', 'width' => 110],
                ['key' => 'name', 'label' => '名称', 'source' => 'core', 'width' => 150],
                ['key' => 'spec', 'label' => '规格型号', 'source' => 'core', 'width' => 160],
                ['key' => 'brand', 'label' => '品牌', 'source' => 'material', 'width' => 100],
                ['key' => 'model', 'label' => '型号', 'source' => 'material', 'width' => 110],
                ['key' => 'process_step', 'label' => '使用工序', 'source' => 'line', 'width' => 100],
                ['key' => 'qty', 'label' => '用量', 'source' => 'line', 'width' => 70],
                ['key' => 'unit', 'label' => '单位', 'source' => 'line', 'width' => 60],
                ['key' => 'remark', 'label' => '备注', 'source' => 'line', 'width' => 130],
            ],
        ],

        'assembly' => [
            'label' => '组件',
            'short' => '组件',
            'icon' => 'fa-cubes',
            'major' => ['SM', 'FG', 'SP'],
            'description' => '半成品 / 成品 / 备件：型号、组成说明、子 BOM、装配工序（多层 BOM 展开用）',
            'material_table' => 'material_assembly',
            'bom_table' => 'bom_items_assembly',
            'material_fields' => [
                ['key' => 'model', 'label' => '型号', 'type' => 'text', 'width' => 130],
                ['key' => 'composition', 'label' => '组成说明', 'type' => 'text', 'width' => 180],
                ['key' => 'sub_bom_code', 'label' => '子 BOM 编号', 'type' => 'text', 'width' => 130],
                ['key' => 'net_weight_g', 'label' => '净重(g)', 'type' => 'number', 'width' => 90],
            ],
            'line_fields' => [
                ['key' => 'sub_bom_code', 'label' => '子 BOM 编号', 'type' => 'text', 'width' => 130],
                ['key' => 'assemble_step', 'label' => '装配工序', 'type' => 'text', 'width' => 110],
            ],
            'columns' => [
                ['key' => 'material_code', 'label' => '物料编码', 'source' => 'core', 'width' => 110],
                ['key' => 'name', 'label' => '名称', 'source' => 'core', 'width' => 150],
                ['key' => 'spec', 'label' => '规格', 'source' => 'core', 'width' => 150],
                ['key' => 'model', 'label' => '型号', 'source' => 'material', 'width' => 110],
                ['key' => 'sub_bom_code', 'label' => '子 BOM', 'source' => 'line', 'width' => 120],
                ['key' => 'assemble_step', 'label' => '装配工序', 'source' => 'line', 'width' => 100],
                ['key' => 'qty', 'label' => '数量', 'source' => 'line', 'width' => 70],
                ['key' => 'unit', 'label' => '单位', 'source' => 'line', 'width' => 60],
                ['key' => 'remark', 'label' => '备注', 'source' => 'line', 'width' => 130],
            ],
        ],

    ],
];
