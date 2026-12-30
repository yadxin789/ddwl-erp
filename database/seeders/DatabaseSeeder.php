<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * P0 初始化：角色+权限+部门+仓库+编号规则+管理员+演示用户+演示数据
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            // v1.3：部门 10 个 + 岗位 29 个（含岗位→角色绑定），由 config/navigation.php 驱动
            PositionSeeder::class,
            // 基础数据归口台账（每类基础数据一个归口部门）
            MasterDataDomainSeeder::class,
            WarehouseSeeder::class,
            NumberSequenceSeeder::class,
            TaxMasterSeeder::class,
            PaymentTermSeeder::class,
            AdminSeeder::class,
            DemoUserSeeder::class,
            // v1.3：29 岗位角色 + 4 兼容角色 + 演示账号岗位绑定（必须在账号创建之后）
            NavigationRoleSeeder::class,
            // 门户一致性：总账/调拨/序列号/CAPA/考勤 权限授予岗位
            PortalParityPermissionSeeder::class,
            // BOM 扩展：快照/ECN/附件/报价/健康/标签/导出 权限授予岗位
            BomExtensionPermissionSeeder::class,
            DemoDataSeeder::class,
            // P1-04 端到端验收剧本（客户/供应商/物料/BOM/销售单/采购单/工单，测试与演示共用）
            AcceptanceSeeder::class,
            ApsSeeder::class,
            // P1-02 A 类物料虚拟标准价（依赖 Acceptance/DemoData 的库存）
            DemoStandardCostSeeder::class,
            // P1-01 六条业务审批流（依赖演示账号 id）
            ApprovalFlowSeeder::class,
            // 研发交付物 37 类字典（创建项目页的任务类型与参与部门来源，必须早于项目模板）
            RndTaskTypeSeeder::class,
            // v1.3 S6b：项目模板预置（2 个可点样例）
            ProjectTemplateSeeder::class,
            // P3-08 电商交易闭环演示店铺与订单（不配置外部接口，不发真实请求）
            EcomDemoSeeder::class,
            // 总账建账：科目表 + 期初余额（依赖库存与标准成本）
            GlSeeder::class,
            // 门户一致性演示数据：调拨单 / 序列号 / CAPA，并把业务单据补记进总账
            PortalParityDemoSeeder::class,
            // BOM Livewire 扩展演示数据：标签模板 / 项目模板 / 报价单（依赖 BOM 与演示账号）
            BomLivewireDemoSeeder::class,
        ]);
    }
}
