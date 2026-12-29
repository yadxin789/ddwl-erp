<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * 门户一致性补丁：为总账 / 调拨 / 序列号 / CAPA / 考勤 授权到对应岗位。
 * 只在岗位角色存在时授予，重复执行无副作用。
 */
class PortalParityPermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'finance.gl.view', 'finance.gl.manage', 'finance.gl.close',
            'inventory.transfer.view', 'inventory.transfer.create', 'inventory.transfer.post',
            'inventory.serial.view', 'inventory.serial.manage',
            'quality.capa.view', 'quality.capa.manage',
            'hr.attendance.view', 'hr.attendance.manage',
        ];

        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $grants = [
            // 财务：会计全量、出纳看总账与凭证、总经理全量
            'role_fin_accountant' => ['finance.gl.view', 'finance.gl.manage', 'finance.gl.close'],
            'role_fin_cashier' => ['finance.gl.view'],
            'role_gm' => ['finance.gl.view', 'finance.gl.close', 'quality.capa.view', 'hr.attendance.view'],
            // 仓库：调拨与序列号
            'role_wh_supervisor' => ['inventory.transfer.view', 'inventory.transfer.create', 'inventory.transfer.post',
                'inventory.serial.view', 'inventory.serial.manage'],
            'role_wh_keeper' => ['inventory.transfer.view', 'inventory.transfer.create', 'inventory.transfer.post',
                'inventory.serial.view', 'inventory.serial.manage'],
            'role_wh_receiver' => ['inventory.transfer.view', 'inventory.serial.view'],
            // 品质：CAPA
            'role_qc_manager' => ['quality.capa.view', 'quality.capa.manage'],
            'role_qc_iqc' => ['quality.capa.view'],
            'role_qc_ipqc' => ['quality.capa.view'],
            'role_qc_fqc' => ['quality.capa.view'],
            // 人事：考勤
            'role_hr_specialist' => ['hr.attendance.view', 'hr.attendance.manage'],
            'role_adm_manager' => ['hr.attendance.view'],
        ];

        foreach ($grants as $roleName => $names) {
            $role = Role::where('name', $roleName)->first();
            if (! $role) {
                continue;
            }
            $role->givePermissionTo($names);
        }

        // 兼容早期 7 个基础角色
        $legacy = [
            'warehouse_supervisor' => ['inventory.transfer.view', 'inventory.transfer.create', 'inventory.transfer.post',
                'inventory.serial.view', 'inventory.serial.manage'],
            'warehouse_keeper' => ['inventory.transfer.view', 'inventory.transfer.create', 'inventory.transfer.post',
                'inventory.serial.view', 'inventory.serial.manage'],
            'quality_supervisor' => ['quality.capa.view', 'quality.capa.manage'],
        ];
        foreach ($legacy as $roleName => $names) {
            Role::where('name', $roleName)->first()?->givePermissionTo($names);
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
