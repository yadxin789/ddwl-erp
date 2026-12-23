<?php

namespace App\Support;

use App\Models\Organization\User;
use Illuminate\Support\Facades\DB;

/**
 * 按权限找通知对象
 *
 * 直接查 spatie 授权表，避开模型全局范围（租户/数据范围）干扰，
 * 保证"该收到通知的岗位"不漏人。
 */
class NotificationRecipients
{
    /**
     * 拥有某权限的用户 ID
     *
     * @return array<int, int>
     */
    public static function byPermission(string $permission): array
    {
        $permissionId = DB::table('permissions')->where('name', $permission)->where('guard_name', 'web')->value('id');
        if (! $permissionId) {
            return [];
        }

        $direct = DB::table('model_has_permissions')
            ->where('permission_id', $permissionId)
            ->where('model_type', User::class)
            ->pluck('model_id');

        $viaRole = DB::table('model_has_roles')
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'model_has_roles.role_id')
            ->where('role_has_permissions.permission_id', $permissionId)
            ->where('model_has_roles.model_type', User::class)
            ->pluck('model_has_roles.model_id');

        return $direct->merge($viaRole)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** @return array<int, int> */
    public static function byRole(string $roleName): array
    {
        $roleId = DB::table('roles')->where('name', $roleName)->where('guard_name', 'web')->value('id');
        if (! $roleId) {
            return [];
        }

        return DB::table('model_has_roles')
            ->where('role_id', $roleId)
            ->where('model_type', User::class)
            ->pluck('model_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
