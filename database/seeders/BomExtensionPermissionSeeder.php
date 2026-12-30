<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * BOM 扩展能力授权：快照 / ECN / 附件 / 报价 / 健康检查 / 标签 / 导出。
 * 幂等：角色不存在则跳过。
 */
class BomExtensionPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // 遵守既有 Q6 决策：不设 export 权限，导出复用 bom.view
        \Illuminate\Support\Facades\DB::table('permissions')->where('name', 'bom.export')->delete();

        $permissions = [
            'bom.snapshot.view', 'bom.snapshot.manage',
            'bom.ecn.view', 'bom.ecn.manage', 'bom.ecn.approve',
            'bom.attachment.view', 'bom.attachment.manage',
            'bom.price.view', 'bom.price.manage',
            'bom.health.view', 'bom.label.print',
            'bom.template.view', 'bom.template.manage',
            'bom.quote.view', 'bom.quote.manage', 'bom.quote.approve',
            'bom.label.template.manage',
        ];
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $all = $permissions;
        $viewOnly = ['bom.snapshot.view', 'bom.ecn.view', 'bom.attachment.view',
            'bom.price.view', 'bom.health.view', 'bom.template.view', 'bom.quote.view'];

        $grants = [
            // 研发：全量维护
            'role_rnd_manager' => array_merge($all, ['bom.quote.approve']),
            'role_eng_hw' => $all,
            'role_eng_sw' => $viewOnly,
            'role_eng_me' => $viewOnly,
            'role_pkg_designer' => $viewOnly,
            'role_id_designer' => $viewOnly,
            // 工艺 / 生产：查看 + 标签
            'role_process_engineer' => ['bom.snapshot.view', 'bom.ecn.view', 'bom.health.view', 'bom.label.print',
                'bom.template.view', 'bom.quote.view'],
            'role_prod_manager' => ['bom.snapshot.view', 'bom.ecn.view', 'bom.health.view',
                'bom.template.view', 'bom.quote.view'],
            // 仓储：标签打印 + 附件查看
            'role_wh_supervisor' => ['bom.label.print', 'bom.attachment.view', 'bom.snapshot.view', 'bom.health.view'],
            'role_wh_keeper' => ['bom.label.print', 'bom.attachment.view'],
            // 品质 / 总经理：审批与查看
            'role_qc_manager' => ['bom.ecn.approve', 'bom.ecn.view', 'bom.snapshot.view', 'bom.health.view', 'bom.attachment.view',
                'bom.quote.view', 'bom.template.view'],
            'role_gm' => ['bom.ecn.approve', 'bom.ecn.view', 'bom.snapshot.view', 'bom.health.view',
                'bom.price.view', 'bom.attachment.view', 'bom.quote.view', 'bom.quote.approve', 'bom.template.view'],
            'role_sys_admin' => $all,
        ];

        foreach ($grants as $roleName => $names) {
            $role = Role::where('name', $roleName)->first();
            if (! $role) {
                continue;
            }
            $role->givePermissionTo($names);
        }

        // 早期基础角色兜底
        foreach (['admin', 'manager', 'engineer'] as $legacy) {
            $role = Role::where('name', $legacy)->first();
            if ($role) {
                $role->givePermissionTo($legacy === 'admin' ? $all : $viewOnly);
            }
        }
    }
}
