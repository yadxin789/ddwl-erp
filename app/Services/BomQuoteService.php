<?php

namespace App\Services;

use App\Models\Bom\BomHeader;
use App\Models\Bom\BomPriceTier;
use Illuminate\Support\Collection;

/**
 * BOM 报价：成本拆解 → 加成定价 → 数量阶梯 / 客户专属价。
 */
class BomQuoteService
{
    /** 默认价格参数（可在表单里覆盖） */
    public const DEFAULTS = [
        'labor_minutes' => 0,
        'labor_rate' => 0,      // 元/小时
        'overhead_rate' => 0.08, // 制造费用率
        'scrap_rate' => 0.02,    // 损耗率
        'margin' => 0.25,        // 目标毛利率
        'tax_rate' => 0.13,
    ];

    public function __construct(protected BomSnapshotService $snapshots)
    {
    }

    /**
     * 单套成本 + 建议报价。
     *
     * @param array<string, float|int> $opts
     * @return array<string, mixed>
     */
    public function quote(BomHeader $bom, array $opts = []): array
    {
        $opts = array_merge(self::DEFAULTS, array_filter($opts, fn ($v) => $v !== null && $v !== ''));
        $payload = $this->snapshots->payload($bom);

        $material = 0.0;
        foreach ($payload as $row) {
            $material += $row['amount'];
        }

        $labor = round((float) $opts['labor_minutes'] / 60 * (float) $opts['labor_rate'], 4);
        $overhead = round($material * (float) $opts['overhead_rate'], 4);
        $scrap = round(($material + $labor) * (float) $opts['scrap_rate'], 4);
        $cost = round($material + $labor + $overhead + $scrap, 4);

        $margin = min(max((float) $opts['margin'], 0), 0.95);
        $price = $margin >= 1 ? $cost : round($cost / (1 - $margin), 2);
        $tax = round($price * (float) $opts['tax_rate'], 2);

        return [
            'material' => round($material, 4),
            'labor' => $labor,
            'overhead' => $overhead,
            'scrap' => $scrap,
            'cost' => $cost,
            'margin' => $margin,
            'price' => $price,
            'profit' => round($price - $cost, 2),
            'tax' => $tax,
            'price_with_tax' => round($price + $tax, 2),
            'options' => $opts,
            'item_count' => count($payload),
        ];
    }

    /** @return Collection<int, BomPriceTier> */
    public function tiers(BomHeader $bom): Collection
    {
        return BomPriceTier::where('bom_header_id', $bom->id)
            ->orderBy('tier_type')
            ->orderBy('min_qty')
            ->get();
    }

    /**
     * 按数量 / 客户取阶梯价；未命中返回 null。
     */
    public function priceFor(BomHeader $bom, float $qty, ?string $customer = null): ?BomPriceTier
    {
        $today = now()->toDateString();
        $query = BomPriceTier::where('bom_header_id', $bom->id)
            ->where(function ($q) use ($today) {
                $q->whereNull('valid_from')->orWhere('valid_from', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('valid_to')->orWhere('valid_to', '>=', $today);
            })
            ->orderByDesc('min_qty');

        if ($customer) {
            $customerTier = (clone $query)
                ->where('tier_type', 'customer')
                ->where('customer_name', $customer)
                ->get()
                ->first(fn (BomPriceTier $t) => $t->covers($qty));
            if ($customerTier) {
                return $customerTier;
            }
        }

        return $query->where('tier_type', 'qty')->get()
            ->first(fn (BomPriceTier $t) => $t->covers($qty));
    }

    /**
     * 依据成本生成建议阶梯（不落库，供一键导入）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function suggestTiers(array $quote): array
    {
        $cost = (float) $quote['cost'];
        $bands = [
            [1, 99, 1.35],
            [100, 499, 1.25],
            [500, 1999, 1.15],
            [2000, null, 1.08],
        ];

        $tiers = [];
        foreach ($bands as [$min, $max, $markup]) {
            $tiers[] = [
                'min_qty' => $min,
                'max_qty' => $max,
                'unit_price' => round($cost * $markup, 2),
                'markup' => $markup,
                'margin' => $cost > 0 ? round(1 - $cost / max($cost * $markup, 0.01), 4) : 0,
            ];
        }

        return $tiers;
    }
}
