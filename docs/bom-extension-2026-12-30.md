# BOM 扩展能力落地说明（2026-12-30）

对应上一轮 `docs/portal-parity-2026-12-29.md` 第四节列出的 7 项缺口，本轮全部补齐并上线。
参照物仍是 `E:\BOM管理`（Composer 包 `electronics-bom/electronics-bom`），**只参照行为，不引入其代码与依赖**；
新增能力全部用本项目既有技术栈（Laravel 12 + Blade + Bootstrap 5 + MySQL）自写实现。

## 一、能力对照（缺口 → 本轮实现）

| 上轮缺口 | 本轮实现 | 入口 | 关键代码 |
|---|---|---|---|
| BOM 快照 | 保存明细 + 单位成本 + 金额的历史副本，含创建人、标签、备注 | `/bom/{id}/snapshots` | `BomSnapshotService::capture()`、`bom_snapshots` |
| 版本对比 | 快照↔当前 / 快照↔快照，按 `type#material_id` 输出新增、删除、用量与单价变化及成本差 | `/bom/{id}/snapshots/{sid}/compare` | `BomSnapshotService::compare()` |
| ECN 中心 + 变更时间线 | 编号 `ECN-YYYYMM-NNN`；状态机 draft→submitted→approved→applied→closed（可 rejected）；明细 add/update/remove；批准后一键应用到分表并升版、退回草稿重审、自动快照；全流程事件留痕 | `/ecn`、`/ecn/{id}` | `BomEcnService`、`bom_ecns`、`bom_ecn_events` |
| 附件 / 文档中心 | 图纸 / 规格书 / 认证 / 其他四类，≤20MB，存 `storage/app/private/bom/{bom_id}`，支持下载与删除 | `/bom/{id}/attachments` | `BomAttachment`、`bom_attachments` |
| 条码标签打印 | Code 39 纯 PHP 生成内联 SVG（离线、无 CDN），批量选物料 × 份数，打印样式只输出标签区 | `/labels` | `Support\Barcode39`、`bom.labels` |
| 报价阶梯 | 成本拆解（材料 / 工时 / 制造费用 / 损耗）→ 目标毛利定价；数量阶梯与客户专属价，有效期校验；按成本一键生成 4 档建议价 | `/bom/{id}/price-tiers` | `BomQuoteService`、`bom_price_tiers` |
| 导出 Excel / PDF | Excel 走 `maatwebsite/excel`（已在本项目依赖内），含合计与表头样式；PDF 走 A4 横向打印视图（浏览器另存 PDF），零新增依赖 | `/bom/{id}/export`、`/bom/{id}/print` | `BomExportService`、`Exports\BomSheetExport` |
| 健康检查 | 重复行、零用量、缺标准成本、循环引用（递归 DFS + 环路径）、物料停用/缺失，分错误与警告计数 | `/bom/{id}/health` | `BomHealthService` |
| 全局搜索 / 命令面板 | 物料、BOM、供应商、客户、销售订单、采购订单、生产工单七类；Ctrl/⌘+K 唤起面板，方向键选择、Enter 打开，关键词防抖 220ms | `/search`、`/search/quick`、顶栏搜索按钮 | `GlobalSearchService`、`partials/command-palette` |

## 二、与参照扩展的差异（如实说明）

1. **未引入 Livewire**：扩展用约 45 个 Livewire 组件做行内编辑；本项目统一 Blade + 表单提交，交互以"页面 + POST"实现，功能等价但无行内即时保存。
2. **PDF 用浏览器打印**而非 tcpdf/dompdf：避免新增依赖，输出 A4 横向、含签字栏，可另存 PDF。
3. **标签码制为 Code 39**（扩展支持多种码制）：覆盖物料编码标签场景，扫码枪通用；未做二维码与模板设计器。
4. **未做**：BOM 项目模板管理、报价单审批流（扩展内也属边缘能力，本项目报价只到"阶梯价维护 + 测算"）。

## 三、权限与菜单

新增权限（`PermissionSeeder` + `BomExtensionPermissionSeeder` 授予岗位）：

```
bom.snapshot.view/manage   bom.ecn.view/manage/approve
bom.attachment.view/manage bom.price.view/manage
bom.health.view            bom.label.print
```

- 不新增 `bom.export`：遵守既有 Q6 决策（`SoDTest::test_no_export_permissions_are_granted`），导出复用 `bom.view`。
- 菜单：研发 6 岗增「ECN 变更中心」，仓储 2 岗增「条码标签」；BOM 详情页新增「BOM 工具」下拉，集中进入快照 / ECN / 文档 / 报价 / 健康 / 导出 / 标签。
- 命令面板对所有登录用户可用，不占菜单位。

## 四、数据表

`bom_snapshots`、`bom_ecns`、`bom_ecn_events`、`bom_attachments`、`bom_price_tiers`
（迁移 `2026_12_30_090000_create_bom_extension_tables.php`）。

## 五、验证

- 新增 `tests/Feature/BomExtensionTest.php` 10 个用例（快照、对比、ECN 全流程与状态机、健康检查重复/零用量/环、报价与阶梯、条码、9 个页面 200、Excel 导出、搜索 JSON）。
- `php artisan test`：**228 passed / 3342 assertions / 144s**。
- 菜单可达性 + 岗位矩阵：3 项 / 1666 断言通过。
- 服务器 `deploy/check.sh`：30 项通过。

## 六、使用路径（演示账号密码 123456）

- 研发：`孙八` → BOM 管理 → 任一 BOM → 右上「BOM 工具」→ 生成快照 / 对比 / 发起变更 / 上传图纸 / 报价 / 健康检查 / 导出。
- 审批：`高远`（总经理）或 `周九`（品质主管）→ ECN 变更中心 → 详情 → 批准 → 应用到 BOM。
- 标签：`李四`（仓库主管）→ 侧栏「条码标签」→ 选物料 → 份数 → 打印。
- 任意账号：`Ctrl+K` 全局搜索。

## 七、Livewire 增强（2026-12-30 第二批）

引入 Livewire 3.6 与 bacon/bacon-qr-code 3.0，对齐参照扩展的行内编辑体验，并补齐四项能力。

| 能力 | 入口 | 说明 |
| --- | --- | --- |
| BOM 行内编辑 | `/bom/{bom}/editor` | 单元格改完即存（用量/单位/损耗率/位号/备注），仅 `draft` 状态可改，已审核需走 ECN；删除行、新增行同样即时生效并同步 `bom_lines` 投影 |
| 报价阶梯行内编辑 | `/bom/{bom}/price-tiers` | 成本参数（工时/工价/制造费用率/废品率/毛利）实时重算 8 张结果卡；阶梯价改价即落库，支持一键按成本生成建议阶梯与直接出报价单 |
| 标签模板设计器 | `/labels/templates` | 尺寸(mm)/每行张数/显示字段/字号/码制（Code39 / 二维码 / 双码）可视化配置，右侧实时预览 3 条样例；二维码内容支持 `{{code}}`、`{{name}}`、`{{spec}}`、`{{date}}`、`{{lot}}` 占位符；可设默认模板 |
| 条码标签打印 | `/labels` | 按所选模板渲染，支持 Code39 + 二维码同张打印，`@media print` 按 mm 尺寸分页 |
| BOM 项目模板 | `/bom/templates` | 从现有 BOM 抽取模板（记录物料编码/用量/损耗/位号/备注），按模板一键开新 BOM；失效物料自动跳过并回报跳过行数 |
| 报价单审批流 | `/quotations` | 草稿 → 提交审批 → 批准/驳回 → 发送客户 → 客户接受 →（可作废）七态状态机，全动作写 `bom_quotation_events` 时间线；编辑页命中阶梯价自动带出单价，右侧实时成本/毛利/含税总额 |

### 数据与权限

- 新表 5 张（迁移 `2026_12_30_150000_create_livewire_extension_tables`）：`label_templates`、`bom_project_templates`、`bom_quotations`、`bom_quotation_events`。
- 新权限：`bom.template.view/manage`、`bom.quote.view/manage/approve`、`bom.label.template.manage`。研发经理/硬件工程师可维护，软件/结构/包装/外观/工艺/生产/品质/总经理可查看，总经理与研发经理可审批报价。仍然不设 `bom.export`（Q6 约束）。
- 菜单：研发 6 岗新增「BOM 项目模板」「报价单」，经理与硬件工程师另有「标签模板设计」；总经理新增「报价单」。
- 演示数据 `BomLivewireDemoSeeder`：2 个标签模板、1 个项目模板、4 张不同状态报价单（草稿/待审批/已批准/已接受）。

### 验证

- 新增 `tests/Feature/BomLivewireExtensionTest.php` 9 个用例：行内编辑（仅 draft、字段白名单、投影同步）、模板设计器保存/设默认/删除与二维码渲染、项目模板生成与失效物料跳过、报价单全流程（含已接受不可作废）、驳回后重新提交、编辑器命中阶梯价。
- `BomExtensionTest` 中报价阶梯用例改为 Livewire 测试。
- 全量：**237 passed / 3405 assertions**；菜单矩阵与岗位矩阵通过。
- 本地冒烟（`http://127.0.0.1:8912`，孙八登录）：`/bom/143/editor`、`/bom/143/price-tiers`、`/bom/templates`、`/bom/templates/create`、`/quotations`、`/quotations/create`、`/labels`、`/labels/templates`、`/labels/templates/1/edit` 全部 200。

### 使用路径补充

- 行内编辑：BOM 详情 →「BOM 工具」→ 行内编辑明细（需 BOM 为草稿）。
- 报价：BOM 详情 →「BOM 工具」→ 报价单 → 新建 → 选 BOM 与数量（自动带阶梯价）→ 保存草稿 → 提交审批；总经理在详情页批准。
- 模板：BOM 详情 →「BOM 工具」→ BOM 项目模板 → 从 BOM 生成 → 详情页填新 BOM 编码与成品物料 → 生成。
