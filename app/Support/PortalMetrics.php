<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 门户首页数据（未登录可见）。
 *
 * 只暴露汇总口径的数量型指标，不做金额、不落任何业务明细：
 *  - 走 DB 查询而非 Eloquent，避免租户/数据范围全局作用域在访客态下取不到上下文；
 *  - 每项单独 try/catch，单张表缺失不影响整页；
 *  - 60 秒缓存，门户被频繁访问时不压库。
 */
class PortalMetrics
{
    private const CACHE_KEY = 'portal:metrics:v1';

    private const CACHE_TTL = 60;

    /**
     * 首页数字条。
     *
     * @return array<int, array{key: string, label: string, value: string, unit: string, icon: string}>
     */
    public function summary(): array
    {
        $raw = Cache::remember(self::CACHE_KEY, self::CACHE_TTL, fn () => [
            'materials' => $this->count('materials'),
            'bom' => $this->count('bom_headers'),
            'wo_open' => $this->countWhereNotIn('production_orders', 'status', ['completed', 'cancelled']),
            'stock_qty' => $this->sum('inventory_stock', 'qty'),
            'customers' => $this->count('customers'),
            'suppliers' => $this->count('suppliers'),
            'warehouses' => $this->count('warehouses'),
            'positions' => $this->count('positions'),
        ]);

        return [
            ['key' => 'materials', 'label' => '物料主数据', 'value' => $this->format($raw['materials']), 'unit' => '条', 'icon' => 'fa-boxes-stacked'],
            ['key' => 'bom', 'label' => 'BOM 清单', 'value' => $this->format($raw['bom']), 'unit' => '套', 'icon' => 'fa-sitemap'],
            ['key' => 'wo_open', 'label' => '在制工单', 'value' => $this->format($raw['wo_open']), 'unit' => '张', 'icon' => 'fa-industry'],
            ['key' => 'stock_qty', 'label' => '库存总量', 'value' => $this->format($raw['stock_qty']), 'unit' => '件', 'icon' => 'fa-warehouse'],
            ['key' => 'customers', 'label' => '客户档案', 'value' => $this->format($raw['customers']), 'unit' => '家', 'icon' => 'fa-handshake'],
            ['key' => 'suppliers', 'label' => '供应商', 'value' => $this->format($raw['suppliers']), 'unit' => '家', 'icon' => 'fa-truck-field'],
            ['key' => 'warehouses', 'label' => '仓库', 'value' => $this->format($raw['warehouses']), 'unit' => '个', 'icon' => 'fa-building'],
            ['key' => 'positions', 'label' => '岗位配置', 'value' => $this->format($raw['positions']), 'unit' => '个', 'icon' => 'fa-user-tie'],
        ];
    }

    /**
     * 功能模块卡片（静态描述，不读库）。
     *
     * @return array<int, array{icon: string, name: string, desc: string, tags: array<int, string>}>
     */
    public function modules(): array
    {
        return [
            ['icon' => 'fa-database', 'name' => '主数据管理', 'desc' => '物料、客户、供应商、品类与单位统一建档，编码规则分层可控。', 'tags' => ['物料编码', '客户/供应商', '单位与品类']],
            ['icon' => 'fa-cart-shopping', 'name' => '销售管理', 'desc' => '报价、订单、发货、退货与应收账款一条链路走通。', 'tags' => ['报价单', '销售订单', '发货/退货']],
            ['icon' => 'fa-file-invoice-dollar', 'name' => '采购管理', 'desc' => '请购、采购订单、到货收货、供应商绩效逐级留痕。', 'tags' => ['请购单', '采购订单', '收货/绩效']],
            ['icon' => 'fa-warehouse', 'name' => '库存仓储', 'desc' => '多仓库多库位、批次与序列号、调拨盘点与库存流水。', 'tags' => ['库位管理', '批次追踪', '调拨盘点']],
            ['icon' => 'fa-industry', 'name' => '生产制造', 'desc' => '工单排产、领料退料、缺料预警与工序报工。', 'tags' => ['生产工单', '领料申请', '缺料分析']],
            ['icon' => 'fa-clipboard-check', 'name' => '质量管理', 'desc' => '检验模板、IQC/IPQC/OQC 记录、不良与纠正措施闭环。', 'tags' => ['检验记录', '不良品', 'CAPA']],
            ['icon' => 'fa-sitemap', 'name' => 'BOM 管理', 'desc' => '多阶 BOM 展开、成本卷积、替代料与库存齐套检查。', 'tags' => ['多阶展开', '成本卷积', '齐套检查']],
            ['icon' => 'fa-coins', 'name' => '财务管理', 'desc' => '总账凭证、应收应付、期间损益结转与年结。', 'tags' => ['总账', '应收应付', '期末结转']],
            ['icon' => 'fa-users', 'name' => '人力资源', 'desc' => '组织架构、员工档案、考勤请假、薪资与绩效。', 'tags' => ['组织岗位', '考勤请假', '薪资绩效']],
            ['icon' => 'fa-bullseye', 'name' => '客户关系', 'desc' => '线索、商机、跟进记录与成交转化分析。', 'tags' => ['线索商机', '跟进记录', '转化分析']],
            ['icon' => 'fa-diagram-project', 'name' => '研发项目', 'desc' => '立项、任务分解、交付物归档与变更单管理。', 'tags' => ['项目任务', '文档归档', 'ECR 变更']],
            ['icon' => 'fa-store', 'name' => '电商对接', 'desc' => '多平台店铺接入、订单归集、对账与库存回写。', 'tags' => ['平台接入', '订单归集', '对账核销']],
        ];
    }

    private function count(string $table): int
    {
        try {
            return (int) DB::table($table)->count();
        } catch (Throwable) {
            return 0;
        }
    }

    /** @param array<int, string> $values */
    private function countWhereNotIn(string $table, string $column, array $values): int
    {
        try {
            return (int) DB::table($table)->whereNotIn($column, $values)->count();
        } catch (Throwable) {
            return 0;
        }
    }

    private function sum(string $table, string $column): float
    {
        try {
            return (float) DB::table($table)->sum($column);
        } catch (Throwable) {
            return 0.0;
        }
    }

    private function format(float|int $value): string
    {
        $value = (float) $value;

        // 大数量级压缩显示，避免门户数字条被撑破。
        if ($value >= 100000000) {
            return rtrim(rtrim(number_format($value / 100000000, 2, '.', ''), '0'), '.') . ' 亿';
        }

        if ($value >= 10000) {
            return rtrim(rtrim(number_format($value / 10000, 2, '.', ''), '0'), '.') . ' 万';
        }

        return number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2);
    }
}