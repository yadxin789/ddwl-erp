<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * 全局搜索：物料 / BOM / 供应商 / 客户 / 销售订单 / 采购订单 / 生产工单。
 *
 * 设计约束：
 *  - 只做只读 LIKE 查询，逐表限制条数，避免大表拖慢；
 *  - 链接按路由是否存在生成，路由缺失时返回列表页兜底，绝不产出死链；
 *  - 供 /search 页面与 Ctrl+K 命令面板（/search/quick JSON）共用。
 */
class GlobalSearchService
{
    /** @var array<string, array{table: string, columns: array<int,string>, title: string, subtitle: array<int,string>, route: string, label: string}> */
    private array $sources;

    public function __construct()
    {
        $this->sources = [
            'materials' => [
                'table' => 'materials',
                'columns' => ['material_code', 'name', 'spec'],
                'title' => 'material_code',
                'subtitle' => ['name', 'spec'],
                'route' => 'materials.index',
                'label' => '物料',
                'icon' => 'fa-cubes',
            ],
            'boms' => [
                'table' => 'bom_headers',
                'columns' => ['bom_code'],
                'title' => 'bom_code',
                'subtitle' => ['version', 'remark'],
                'route' => 'bom.show',
                'label' => 'BOM',
                'icon' => 'fa-sitemap',
            ],
            'suppliers' => [
                'table' => 'suppliers',
                'columns' => ['supplier_code', 'supplier_name', 'contact_person'],
                'title' => 'supplier_name',
                'subtitle' => ['supplier_code', 'contact_person'],
                'route' => 'suppliers.index',
                'label' => '供应商',
                'icon' => 'fa-truck-field',
            ],
            'customers' => [
                'table' => 'customers',
                'columns' => ['customer_code', 'customer_name', 'contact_person'],
                'title' => 'customer_name',
                'subtitle' => ['customer_code', 'contact_person'],
                'route' => 'customers.index',
                'label' => '客户',
                'icon' => 'fa-handshake',
            ],
            'sales_orders' => [
                'table' => 'sales_orders',
                'columns' => ['order_no'],
                'title' => 'order_no',
                'subtitle' => ['status', 'total_amount'],
                'route' => 'sales.orders.show',
                'label' => '销售订单',
                'icon' => 'fa-file-invoice-dollar',
            ],
            'purchase_orders' => [
                'table' => 'purchase_orders',
                'columns' => ['po_no'],
                'title' => 'po_no',
                'subtitle' => ['status', 'total_amount'],
                'route' => 'purchase.orders.show',
                'label' => '采购订单',
                'icon' => 'fa-file-invoice',
            ],
            'work_orders' => [
                'table' => 'production_orders',
                'columns' => ['order_no'],
                'title' => 'order_no',
                'subtitle' => ['status'],
                'route' => 'production.orders.show',
                'label' => '生产工单',
                'icon' => 'fa-industry',
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>> 分组结果
     */
    public function search(string $keyword, int $limit = 6): array
    {
        $keyword = trim($keyword);
        if ($keyword === '') {
            return [];
        }

        $groups = [];
        foreach ($this->sources as $key => $source) {
            if (! Schema::hasTable($source['table'])) {
                continue;
            }

            $columns = array_values(array_filter(
                $source['columns'],
                fn ($c) => Schema::hasColumn($source['table'], $c)
            ));
            if ($columns === []) {
                continue;
            }

            $rows = DB::table($source['table'])
                ->select(array_values(array_unique(array_merge(
                    ['id'],
                    $columns,
                    array_values(array_filter($source['subtitle'], fn ($c) => Schema::hasColumn($source['table'], $c)))
                ))))
                ->where(function ($q) use ($columns, $keyword) {
                    foreach ($columns as $column) {
                        $q->orWhere($column, 'like', "%{$keyword}%");
                    }
                })
                ->limit($limit)
                ->get();

            if ($rows->isEmpty()) {
                continue;
            }

            $items = [];
            foreach ($rows as $row) {
                $items[] = [
                    'id' => (int) $row->id,
                    'title' => (string) ($row->{$source['title']} ?? ('#'.$row->id)),
                    'subtitle' => $this->subtitle($row, $source['subtitle']),
                    'url' => $this->urlFor($source['route'], (int) $row->id),
                ];
            }

            $groups[] = [
                'key' => $key,
                'label' => $source['label'],
                'icon' => $source['icon'],
                'items' => $items,
            ];
        }

        return $groups;
    }

    /** 扁平化，供命令面板一次性渲染 */
    public function flat(string $keyword, int $limit = 6): array
    {
        $flat = [];
        foreach ($this->search($keyword, $limit) as $group) {
            foreach ($group['items'] as $item) {
                $flat[] = $item + ['group' => $group['label'], 'icon' => $group['icon']];
            }
        }

        return $flat;
    }

    private function subtitle(object $row, array $columns): string
    {
        $parts = [];
        foreach ($columns as $column) {
            $value = $row->{$column} ?? null;
            if ($value !== null && $value !== '') {
                $parts[] = $column === 'total_amount' && is_numeric($value)
                    ? number_format((float) $value, 2)
                    : (string) $value;
            }
        }

        return implode(' · ', array_slice($parts, 0, 2));
    }

    private function urlFor(string $route, int $id): ?string
    {
        try {
            if (Route::has($route)) {
                return $route === 'materials.index' ? route($route).'#material-'.$id : route($route, $id);
            }
            if (Route::has('materials.show')) {
                return route('materials.show', $id);
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }
}
