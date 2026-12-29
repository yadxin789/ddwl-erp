<?php

namespace Database\Seeders;

use App\Models\Finance\GlAccount;
use App\Models\Finance\GlVoucher;
use App\Services\LedgerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 总账建账：会计科目表 + 期初余额（按当前应收/应付/库存/资金倒推实收资本）。
 * 幂等：科目按 code 唯一，期初凭证按 source_type=opening 唯一。
 */
class GlSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            // 资产
            ['1001', '库存现金', 'asset', 'D'],
            ['1002', '银行存款', 'asset', 'D'],
            ['1012', '其他货币资金', 'asset', 'D'],
            ['1122', '应收账款', 'asset', 'D'],
            ['1123', '预付账款', 'asset', 'D'],
            ['1221', '其他应收款', 'asset', 'D'],
            ['1403', '原材料', 'asset', 'D'],
            ['1405', '库存商品', 'asset', 'D'],
            ['1408', '委托加工物资', 'asset', 'D'],
            ['1601', '固定资产', 'asset', 'D'],
            ['1602', '累计折旧', 'asset', 'C'],
            ['1701', '无形资产', 'asset', 'D'],
            ['1901', '待处理财产损溢', 'asset', 'D'],
            // 负债
            ['2001', '短期借款', 'liability', 'C'],
            ['2202', '应付账款', 'liability', 'C'],
            ['2203', '预收账款', 'liability', 'C'],
            ['2211', '应付职工薪酬', 'liability', 'C'],
            ['2221', '应交税费', 'liability', 'C'],
            ['2221.01', '应交税费—应交增值税（销项税额）', 'liability', 'C'],
            ['2221.02', '应交税费—应交增值税（进项税额）', 'liability', 'D'],
            ['2221.03', '应交税费—应交所得税', 'liability', 'C'],
            ['2241', '其他应付款', 'liability', 'C'],
            // 所有者权益
            ['4001', '实收资本', 'equity', 'C'],
            ['4002', '资本公积', 'equity', 'C'],
            ['4101', '盈余公积', 'equity', 'C'],
            ['4103', '本年利润', 'equity', 'C'],
            ['4104', '利润分配—未分配利润', 'equity', 'C'],
            // 成本
            ['5001', '生产成本', 'expense', 'D'],
            ['5101', '制造费用', 'expense', 'D'],
            // 损益
            ['6001', '主营业务收入', 'income', 'C'],
            ['6051', '其他业务收入', 'income', 'C'],
            ['6111', '投资收益', 'income', 'C'],
            ['6301', '营业外收入', 'income', 'C'],
            ['6401', '主营业务成本', 'expense', 'D'],
            ['6402', '其他业务成本', 'expense', 'D'],
            ['6403', '税金及附加', 'expense', 'D'],
            ['6601', '销售费用', 'expense', 'D'],
            ['6602', '管理费用', 'expense', 'D'],
            ['6603', '财务费用', 'expense', 'D'],
            ['6701', '资产减值损失', 'expense', 'D'],
            ['6711', '营业外支出', 'expense', 'D'],
            ['6801', '所得税费用', 'expense', 'D'],
            ['6901', '以前年度损益调整', 'expense', 'D'],
        ];

        foreach ($accounts as [$code, $name, $category, $direction]) {
            GlAccount::firstOrCreate(['code' => $code], [
                'name' => $name,
                'category' => $category,
                'direction' => $direction,
                'is_active' => true,
            ]);
        }

        if (GlVoucher::where('source_type', 'opening')->exists()) {
            return;
        }
        if (GlAccount::count() === 0) {
            return;
        }

        $inventoryValue = (float) DB::table('inventory_stock as s')
            ->join('materials as m', 'm.id', '=', 's.material_id')
            ->leftJoin('material_standard_costs as c', function ($join) {
                $join->on('c.material_id', '=', 'm.id')->where('c.status', '=', 'active');
            })
            ->selectRaw('COALESCE(SUM(s.qty * COALESCE(c.standard_cost, 0)), 0) as v')
            ->value('v');

        $ar = (float) DB::table('customer_invoices')
            ->selectRaw('COALESCE(SUM(amount + tax_amount - paid_amount), 0) as v')->value('v');
        $ap = (float) DB::table('supplier_bills')
            ->selectRaw('COALESCE(SUM(amount - paid_amount), 0) as v')->value('v');

        $cash = 50000.0;
        $bank = 500000.0;
        $inventory = $inventoryValue > 0 ? round($inventoryValue, 2) : 300000.0;
        $capital = round($cash + $bank + $inventory + $ar - $ap, 2);
        if ($capital <= 0) {
            $capital = round($cash + $bank + $inventory, 2);
            $ar = 0;
            $ap = 0;
        }

        app(LedgerService::class)->createOpeningVoucher(
            now()->startOfYear()->toDateString(),
            $cash,
            $bank,
            $inventory,
            max($ar, 0),
            max($ap, 0),
            $capital
        );
    }
}
