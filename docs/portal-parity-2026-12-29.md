# 门户首页与系统一致性核对（2026-12-29）

本文记录门户首页每一条对外宣称对应到系统里的**真实实现入口**，以及 BOM 扩展（`E:\BOM管理`）功能的对照状态。
原则：门户写的功能必须在系统里能点开、能操作、能落库；做不到的从门户删除或改为已验证口径，不保留"宣传件"。

## 一、门户 12 张功能卡 → 实现对照

| 门户卡片 | 宣称能力 | 系统实现（本轮补齐后） | 状态 |
| --- | --- | --- | --- |
| 主数据管理 | 物料/客户/供应商/品类/单位 | `materials`、`customers`、`suppliers`、物料分类与单位字典、编码规则 | 已实现 |
| 销售管理 | 报价、订单、发货、退货、应收 | `sales_quotes`、`sales_orders`、`shipments`、`customer_returns`、`customer_invoices` | 已实现 |
| 采购管理 | 请购、采购订单、收货、供应商绩效 | `purchase_requisitions`、`purchase_orders`、`goods_receipts`、供应商绩效页 | 已实现 |
| 库存仓储 | 多仓多库位、批次与序列号、调拨盘点、流水 | 原有多仓多库位/批次/盘点/流水 + 本轮新增 **库存调拨单**（`/inventory/transfers`）与 **序列号台账**（`/inventory/serials`） | 已实现 |
| 生产制造 | 工单、领料退料、缺料、报工 | `production_orders`、`material_issues`、`shortages`、报工页 | 已实现 |
| 质量管理 | 检验模板、IQC/IPQC/OQC、不良、CAPA | 原检验/不良 + 本轮新增 **纠正措施 CAPA**（`/quality/capas`，可登记/关闭） | 已实现 |
| BOM 管理 | 多阶展开、成本卷积、替代料、齐套 | 原分类型 BOM/导入/齐套 + 本轮新增 **多阶树 + 成本卷积 + 替代料 + 反查**（`/bom/{id}/tree`、`/bom/where-used/{material}`） | 已实现（扩展功能对照见第二节） |
| 财务管理 | 总账凭证、应收应付、期末结转、年结 | 原应收/应付/收付款/现金日记账/银行对账/标准成本 + 本轮新增 **总账**：科目表、凭证中心、试算平衡、期末损益结转、结账/反结账、年结（`/finance/gl/*`） | 已实现 |
| 人力资源 | 组织、档案、考勤请假、薪资绩效 | 原组织/员工/请假/薪资/绩效 + 本轮新增 **考勤管理**（`/hr/attendances`，09:00/18:00 自动判定迟到早退缺勤） | 已实现 |
| 客户关系 | 线索、商机、跟进、转化 | `crm_leads`、`crm_opportunities`、跟进记录 | 已实现 |
| 研发项目 | 立项、任务、交付物、ECR | `rnd_projects`、任务、交付物、`ecr_change_orders` | 已实现 |
| 电商对接 | 多平台店铺、订单归集、对账回写 | 平台配置、`ecom_orders`、对账页（真实平台接口为适配器骨架） | 已实现（接口为适配器） |

## 二、系统能力三条

1. **流程留痕**：主单/明细、审核/反审核已具备，`operation_logs` 由 Eloquent 全局事件记录。
2. **库存与总账联动 + 域事件**：本轮新增 `LedgerService::syncBusinessDocuments()`，把销售发票、采购账单、收付款、库存调整按单据幂等补记成凭证；
   凭证过账、期间结账、年结、调拨过账都会写 `domain_events`（`DomainEventLogger`）。
3. **适配环境**：openEuler 24.03 已实机验证；Windows 本地开发验证；Ubuntu 未实机验证，门户文案已改为"openEuler 已实机验证"，不再宣称 Ubuntu。

## 三、数据概览 8 项口径

| 指标 | 口径 | 说明 |
| --- | --- | --- |
| 物料主数据 | `materials` 行数 | 条 |
| BOM 清单 | `bom_headers` 行数 | 套 |
| 在制工单 | `production_orders` 中非 completed/cancelled | 张 |
| PCS 库存 | 仅 `materials.unit = 'PCS'` 的 `inventory_stock.qty` 合计 | 修复了原先把 K/SET/PCS 混加的错口径 |
| 序列号台账 | `inventory_serials` 行数 | 条（本轮新增） |
| 总账凭证 | `gl_vouchers` 行数 | 张（本轮新增） |
| 客户档案 | `customers` 行数 | 家 |
| 供应商 | `suppliers` 行数 | 家 |

## 四、BOM 扩展（E:\BOM管理）功能对照

| 扩展能力 | ddwl-erp 状态 | 入口/说明 |
| --- | --- | --- |
| 分类型 BOM 明细（电子/结构/PCB/包装/耗材/装配） | 已有 | `bom_items_*` + `/bom/{id}` 多标签 |
| Excel 导入 + 列模板 | 已有 | `/bom/import`、`bom_column_templates` |
| 齐套检查 | 已有 | `/bom/{id}/stock-check` |
| ECR 变更单 | 已有 | `ecr_change_orders` |
| 多阶 BOM 树 | **本轮新增** | `/bom/{id}/tree` |
| 成本卷积（子件递归、标准成本优先） | **本轮新增** | `BomCostService::rollup()` |
| 替代料维护 | **本轮新增** | `/bom/{id}/tree#alternates`（`bom_alternates`） |
| Where-used 反查 | **本轮新增** | `/bom/where-used/{material}` |
| 版本对比 / 快照 | 未实现 | 规划：`bom_snapshots` + 两版本差异页 |
| ECN 中心 / 变更时间线 | 部分（仅 ECR 单据） | 规划：ECN 审批流 + 影响分析 |
| 文档中心 / 附件 | 未实现（有通用资料文件） | 规划：BOM 级附件与版本归档 |
| 条码/标签打印 | 未实现 | 规划：物料/库位标签模板 |
| 报价阶梯 | 未实现 | 规划：`bom_quote_tiers` |
| BOM 导出（Excel/PDF） | 未实现 | 规划：复用现有 Excel 导出基础设施 |
| 全局搜索 / 命令面板 | 未实现 | 规划：物料/编码/位号统一检索 |
| 健康检查（重复行、零用量、缺标准成本、环） | 未实现 | 规划：`BomHealthService` |

> 说明：扩展是含 Livewire 组件、快照、ECN、文档、条码、报价与导出在内的完整子系统，本轮先交付"结构 + 成本 + 替代 + 反查"这四条主干，其余按上表逐项补齐，避免一次性堆代码导致不可维护。

---

## 七、2026-12-30 更新：BOM 扩展缺口已全部补齐

上表"未实现"的 7 项（快照、版本对比、ECN 中心与时间线、附件/文档中心、条码标签、报价阶梯、Excel/PDF 导出、全局搜索、健康检查）已全部自写实现并上线，
对照表、差异说明、权限与验证记录见 [`docs/bom-extension-2026-12-30.md`](bom-extension-2026-12-30.md)。
