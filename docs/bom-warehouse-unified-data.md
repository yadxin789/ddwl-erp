# BOM 与仓库统一数据底座

> 对应需求：物料按类型分表、设计软件 BOM 直导、仓库与 BOM 同构、BOM 齐套检查、
> 生产缺料清单、研发/仓储/生产共用一套物料与 BOM 数据。

## 1. 为什么分表

不同类型的物料字段差异很大：电子料要位号、封装、MPN；结构件要图号、材质、表面处理；
PCB 要层数、板厚；包材要印刷内容。单表塞进所有字段只会得到一堆空列。

因此：

- `materials` 只保留**全类型共用**的字段（料号、名称、规格、单位、大类、审批状态……），
  料号全公司唯一，是所有部门的唯一主键；
- 每个类型一张**属性表**（1:1），存该类型专属字段；
- BOM 明细按类型拆成**明细表**，各表带类型专属列；
- 同一张 BOM 的各类明细通过 `bom_code` + `product_code` 串起来。

类型注册表在 `config/material-types.php`，代码统一走 `App\Support\MaterialTypeRegistry`，
新增类型只改配置（加表迁移 + 配置项），不改业务代码。

| 类型 | 代码 | 物料属性表 | BOM 明细表 | 专属列示例 |
|---|---|---|---|---|
| 电子料 | electronic | `material_electronics` | `bom_items_electronic` | designator、side、mount_type |
| 结构件 | structural | `material_structural` | `bom_items_structural` | assemble_position、drawing_rev |
| 电路板 | pcb | `material_pcbs` | `bom_items_pcb` | panel_position、panel_qty |
| 包材 | packaging | `material_packaging` | `bom_items_packaging` | pack_level |
| 辅料 | consumable | `material_consumables` | `bom_items_consumable` | process_step |
| 组件/成品 | assembly | `material_assemblies` | `bom_items_assembly` | sub_bom_code、assemble_step |

`bom_lines` 保留为**兼容投影**：所有写入先落分表，再由
`BomStructureService::syncLegacy()` 单向同步回 `bom_lines`，让 MRP、标准成本、
ECR 影响分析等历史查询不用改。反过来，如果某张 BOM 只有 `bom_lines`（旧入口、外部脚本写入），
`BomStructureService::ensureSplitRows()` 会在首次读取时按物料类型回填分表。

## 2. BOM 详情：多标签页

`/bom/{id}` 按类型分标签展示，每个标签一种物料的清单，表头来自该类型的字段配置：

- 概览 / 齐套检查 两个固定标签；
- 6 个类型标签，标签上带行数徽标，空类型也保留（说明"这类还没有维护"）；
- 支持在标签内手工加行、删行（`bom.lines.store` / `bom.lines.destroy`），
  选错类型会被服务层直接拒绝；
- 「重新检查齐套」按钮触发 `bom.stockcheck`。

## 3. 设计软件 BOM 直导

`config/bom-import-profiles.php` 内置表头别名表：

| profile | 适用 | 默认类型 |
|---|---|---|
| altium | Altium Designer（Designator/Comment/Footprint/Quantity/MPN…） | 电子料 |
| kicad | KiCad（Reference/Value/Footprint…） | 电子料 |
| orcad | OrCAD / Allegro | 电子料 |
| pads | PADS | 电子料 |
| easyeda | 立创 EDA / 嘉立创（中文表头） | 电子料 |
| solidworks | SolidWorks / ProE / UG（序号/零件号/图号/材质…） | 结构件 |
| generic | 通用 Excel（中英混排，按列和名称关键字逐行判断） | 混合 |

导入流程：上传 → 自动识别设计软件（也可手选 profile / 指定类型）→ 预览按类型分组 →
确认生成 draft BOM（同时写入对应分表 + `bom_lines`）→ 审核通过触发齐套检查。

未匹配到料号的行**自动建档**：`materials.approval_status = pending`，
进「物料待审核」由研发/仓库负责人审批，审批通过才补库存卡并转正常可用。

## 4. 齐套检查（BOM 批准后）

`BomReadinessService::check()`：

1. 按分表汇总每料的单台用量（含损耗）；
2. 查全公司可用库存；
3. 仓库没有库存卡的料 → **自动补建库存卡（0 数量）**并记录；
4. 待审核物料 → 通知有 `material.approve` 的岗位；
5. 结果写 `bom_stock_checks` / `bom_stock_check_lines`，回写 `bom_headers.readiness`
   （ok / shortage / unknown）与 `last_checked_at`；
6. 缺料时通知仓库主管、物料审批人。

BOM 列表直接显示齐套状态，不用点进去才知道缺不缺料。

## 5. 生产缺料清单

生产工单**下达**时自动跑一次（也可在工单详情点「缺料检查」）：

- 展开 BOM 需求 × 计划数量，对比可用库存；
- 有缺口则生成 `material_shortages`（单号 `MSyyyyMMdd-xxxx`）+ 明细行
  （需求 / 可用 / 缺口 / 建议处理：采购 or 自制）；
- 同一工单只保留一张未结清单，齐套时自动关闭旧清单；
- 通知采购、仓库、生产三个岗位，并给责任人发待办；
- 「缺料清单」页面可筛选未结/已结，详情页可直接看到每料的缺口与建议。

## 6. 权限

| 动作 | 权限 |
|---|---|
| 看 BOM / 物料 | `bom.view` / `material.list`、`material.read` |
| 维护 BOM 明细 | `bom.edit` |
| 导入 BOM | `bom.import` |
| 审核 BOM | `bom.approve` |
| 新建/修改物料 | `material.create` / `material.edit` |
| 审批新物料 | `material.approve` |
| 仓库台账 | `warehouse.view` / `inventory.view` |
| 缺料清单 | `production.order.view`、`warehouse.view`、`purchase.view` 任一 |

## 7. 关键代码位置

- 类型注册：`config/material-types.php`、`app/Support/MaterialTypeRegistry.php`
- BOM 读写唯一入口：`app/Services/BomStructureService.php`
- 导入：`app/Services/BomImportService.php`、`app/Support/BomImport/*`、`app/Services/BomClassifier.php`
- 齐套：`app/Services/BomReadinessService.php`、`app/Services/StockAvailabilityService.php`
- 缺料：`app/Services/ShortageService.php`
- 物料建档/审批：`app/Services/MaterialService.php`、`app/Http/Controllers/MaterialController.php`
- 页面：`resources/views/bom/{index,show,import,preview}.blade.php`、
  `resources/views/materials/*`、`resources/views/warehouse/materials.blade.php`、
  `resources/views/production/{shortages,shortage-show}.blade.php`
- 测试：`tests/Feature/BomStructureTest.php`（8 个用例覆盖上述 6 条要求）
