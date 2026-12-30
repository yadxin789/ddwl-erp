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
