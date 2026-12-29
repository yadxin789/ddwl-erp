<?php

namespace App\Services;

use App\Models\Finance\CustomerInvoice;
use App\Models\Finance\GlAccount;
use App\Models\Finance\GlPeriod;
use App\Models\Finance\GlVoucher;
use App\Models\Finance\Payment;
use App\Models\Finance\SupplierBill;
use App\Models\Inventory\InventoryAdjustment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 总账服务：建账（科目/期间）、凭证（手工 + 业务单据自动补记）、试算平衡、期末结转与年结。
 *
 * 设计要点：
 * - 一张凭证借贷必须相等，差额 > 0.005 直接拒绝；
 * - 系统单据按 (source_type, source_id) 唯一，重复同步不会重复记账；
 * - 已结账期间拒绝再记账，除非显式 allowClosed（年结凭证用）。
 */
class LedgerService
{
    /** 常用科目编码 */
    public const CASH = '1001';
    public const BANK = '1002';
    public const AR = '1122';
    public const RAW = '1403';
    public const FINISHED = '1405';
    public const AP = '2202';
    public const VAT_OUT = '2221.01';
    public const VAT_IN = '2221.02';
    public const PROFIT_YEAR = '4103';
    public const PROFIT_RETAINED = '4104';
    public const REVENUE = '6001';
    public const COST = '6401';
    public const ASSET_LOSS = '1901';

    public function __construct(protected DomainEventLogger $events)
    {
    }

    /** @return Collection<string, GlAccount> */
    public function accounts(): Collection
    {
        return GlAccount::orderBy('code')->get()->keyBy('code');
    }

    public function ensurePeriod(int $year, int $month): GlPeriod
    {
        return GlPeriod::firstOrCreate(
            ['year' => $year, 'month' => $month],
            ['status' => 'open']
        );
    }

    public function isClosed(int $year, int $month): bool
    {
        return GlPeriod::where('year', $year)->where('month', $month)->where('status', 'closed')->exists();
    }

    /**
     * 创建凭证。$meta 支持 voucher_date / memo / source_type / source_id / allow_closed。
     * 返回已过账（或草稿）凭证；同来源单据已存在时直接返回原凭证（幂等）。
     */
    public function createVoucher(array $meta, array $rawLines, bool $post = true): GlVoucher
    {
        $sourceType = $meta['source_type'] ?? 'manual';
        $sourceId = $meta['source_id'] ?? null;

        if ($sourceId !== null && $sourceType !== 'manual') {
            $existing = GlVoucher::where('source_type', $sourceType)->where('source_id', $sourceId)->first();
            if ($existing) {
                return $existing;
            }
        }

        $accounts = $this->accounts();
        $lines = [];
        $debit = 0.0;
        $credit = 0.0;

        foreach (array_values($rawLines) as $i => $row) {
            $d = round((float) ($row['debit'] ?? 0), 2);
            $c = round((float) ($row['credit'] ?? 0), 2);
            if ($d <= 0 && $c <= 0) {
                continue;
            }
            $code = (string) $row['account_code'];
            $account = $accounts->get($code);
            if (! $account) {
                throw new \InvalidArgumentException("科目 {$code} 不存在，无法记账。");
            }
            $debit += $d;
            $credit += $c;
            $lines[] = [
                'line_no' => count($lines) + 1,
                'account_code' => $code,
                'account_name' => $account->name,
                'debit' => $d,
                'credit' => $c,
                'memo' => $row['memo'] ?? null,
                'partner_type' => $row['partner_type'] ?? null,
                'partner_id' => $row['partner_id'] ?? null,
            ];
        }

        if (count($lines) < 2) {
            throw new \InvalidArgumentException('凭证至少需要两条有金额的分录。');
        }
        if (abs($debit - $credit) > 0.005) {
            throw new \InvalidArgumentException(sprintf('借贷不平衡：借方 %.2f，贷方 %.2f。', $debit, $credit));
        }

        $date = Carbon::parse($meta['voucher_date'] ?? now()->toDateString());
        $year = (int) $date->year;
        $month = (int) $date->month;
        $period = $this->ensurePeriod($year, $month);

        if ($period->isClosed() && empty($meta['allow_closed'])) {
            throw new \RuntimeException("会计期间 {$period->label()} 已结账，不能再记账。");
        }

        return DB::transaction(function () use ($meta, $lines, $post, $sourceType, $sourceId, $date, $year, $month, $debit, $credit) {
            $voucher = GlVoucher::create([
                'voucher_no' => $this->nextVoucherNo($year, $month),
                'voucher_date' => $date->toDateString(),
                'period_year' => $year,
                'period_month' => $month,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'memo' => $meta['memo'] ?? null,
                'status' => 'draft',
                'total_debit' => round($debit, 2),
                'total_credit' => round($credit, 2),
                'created_by' => Auth::id(),
            ]);

            foreach ($lines as $line) {
                $voucher->lines()->create($line);
            }

            if ($post) {
                $voucher->update([
                    'status' => 'posted',
                    'posted_by' => Auth::id(),
                    'posted_at' => now(),
                ]);
                $this->events->emit('voucher.posted', 'gl_voucher', $voucher->id, [
                    'voucher_no' => $voucher->voucher_no,
                    'amount' => (float) $voucher->total_debit,
                    'source' => $sourceType,
                ]);
            }

            return $voucher->refresh();
        });
    }

    public function post(GlVoucher $voucher, ?int $userId = null): GlVoucher
    {
        if ($voucher->isPosted()) {
            return $voucher;
        }
        if ($this->isClosed($voucher->period_year, $voucher->period_month)) {
            throw new \RuntimeException("会计期间 {$voucher->period_year}-{$voucher->period_month} 已结账，不能过账。");
        }
        if (abs((float) $voucher->total_debit - (float) $voucher->total_credit) > 0.005) {
            throw new \RuntimeException('凭证借贷不平衡，不能过账。');
        }

        $voucher->update([
            'status' => 'posted',
            'posted_by' => $userId ?? Auth::id(),
            'posted_at' => now(),
        ]);
        $this->events->emit('voucher.posted', 'gl_voucher', $voucher->id, [
            'voucher_no' => $voucher->voucher_no,
            'amount' => (float) $voucher->total_debit,
        ]);

        return $voucher->refresh();
    }

    /**
     * 试算平衡表：期初余额（本期之前累计）+ 本期发生额 + 期末余额。
     * @return array{rows: array<int, array<string, mixed>>, debit: float, credit: float, balanced: bool}
     */
    public function trialBalance(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = (clone $start)->endOfMonth();

        $aggregate = function (?Carbon $from = null, ?Carbon $to = null) {
            $q = DB::table('gl_voucher_lines as l')
                ->join('gl_vouchers as v', 'v.id', '=', 'l.gl_voucher_id')
                ->where('v.status', 'posted')
                ->selectRaw('l.account_code, SUM(l.debit) as d, SUM(l.credit) as c')
                ->groupBy('l.account_code');
            if ($from) {
                $q->whereDate('v.voucher_date', '>=', $from->toDateString());
            }
            if ($to) {
                $q->whereDate('v.voucher_date', '<=', $to->toDateString());
            }

            return $q->get()->keyBy('account_code');
        };

        $opening = $aggregate(null, $start->copy()->subDay());
        $period = $aggregate($start, $end);

        $rows = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($this->accounts() as $code => $account) {
            $openNet = (float) ($opening[$code]->d ?? 0) - (float) ($opening[$code]->c ?? 0);
            $pd = (float) ($period[$code]->d ?? 0);
            $pc = (float) ($period[$code]->c ?? 0);
            $closeNet = $openNet + $pd - $pc;

            $openBalance = $account->direction === 'D' ? $openNet : -$openNet;
            $closeBalance = $account->direction === 'D' ? $closeNet : -$closeNet;

            if (abs($openNet) < 0.005 && abs($pd) < 0.005 && abs($pc) < 0.005) {
                continue;
            }

            $rows[] = [
                'code' => (string) $code,
                'name' => $account->name,
                'category' => $account->categoryLabel(),
                'direction' => $account->direction === 'D' ? '借' : '贷',
                'opening' => round($openBalance, 2),
                'debit' => round($pd, 2),
                'credit' => round($pc, 2),
                'closing' => round($closeBalance, 2),
            ];
            $totalDebit += $pd;
            $totalCredit += $pc;
        }

        return [
            'rows' => $rows,
            'debit' => round($totalDebit, 2),
            'credit' => round($totalCredit, 2),
            'balanced' => abs($totalDebit - $totalCredit) < 0.005,
        ];
    }

    /** 科目余额（借方为正），截止到指定日期 */
    public function balanceOf(string $code, ?string $until = null): float
    {
        $q = DB::table('gl_voucher_lines as l')
            ->join('gl_vouchers as v', 'v.id', '=', 'l.gl_voucher_id')
            ->where('v.status', 'posted')
            ->where('l.account_code', $code);
        if ($until) {
            $q->whereDate('v.voucher_date', '<=', $until);
        }

        $row = $q->selectRaw('COALESCE(SUM(l.debit),0) - COALESCE(SUM(l.credit),0) as net')->first();

        return round((float) ($row->net ?? 0), 2);
    }

    /**
     * 期末结转：把本期损益类科目余额结转到本年利润（4103），随后锁定期间。
     */
    public function closePeriod(int $year, int $month, ?int $userId = null): ?GlVoucher
    {
        $period = $this->ensurePeriod($year, $month);
        if ($period->isClosed()) {
            throw new \RuntimeException("会计期间 {$period->label()} 已结账。");
        }

        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = (clone $start)->endOfMonth();

        $balances = DB::table('gl_voucher_lines as l')
            ->join('gl_vouchers as v', 'v.id', '=', 'l.gl_voucher_id')
            ->join('gl_accounts as a', 'a.code', '=', 'l.account_code')
            ->where('v.status', 'posted')
            ->whereIn('a.category', ['income', 'expense'])
            ->whereBetween('v.voucher_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('l.account_code, a.name, SUM(l.debit) - SUM(l.credit) as net')
            ->groupBy('l.account_code', 'a.name')
            ->get()
            ->filter(fn ($row) => abs((float) $row->net) >= 0.005);

        if ($balances->isEmpty()) {
            $period->update(['status' => 'closed', 'closed_at' => now(), 'closed_by' => $userId ?? Auth::id()]);
            $this->events->emit('period.closed', 'gl_period', $period->id, ['period' => $period->label(), 'voucher' => null]);

            return null;
        }

        $lines = [];
        $debit = 0.0;
        $credit = 0.0;
        foreach ($balances as $row) {
            $net = round((float) $row->net, 2);
            if ($net < 0) {
                // 收入类：贷方余额 → 借方结平
                $lines[] = ['account_code' => $row->account_code, 'debit' => abs($net), 'credit' => 0, 'memo' => '结转本期损益'];
                $debit += abs($net);
            } else {
                $lines[] = ['account_code' => $row->account_code, 'debit' => 0, 'credit' => $net, 'memo' => '结转本期损益'];
                $credit += $net;
            }
        }

        $diff = round($debit - $credit, 2);
        if ($diff > 0) {
            $lines[] = ['account_code' => self::PROFIT_YEAR, 'debit' => 0, 'credit' => $diff, 'memo' => '本期利润'];
            $credit += $diff;
        } elseif ($diff < 0) {
            $lines[] = ['account_code' => self::PROFIT_YEAR, 'debit' => abs($diff), 'credit' => 0, 'memo' => '本期亏损'];
            $debit += abs($diff);
        }

        $voucher = $this->createVoucher([
            'voucher_date' => $end->toDateString(),
            'memo' => "期末损益结转 {$period->label()}",
            'source_type' => 'closing',
            'source_id' => $period->id,
            'allow_closed' => true,
        ], $lines);

        $period->update(['status' => 'closed', 'closed_at' => now(), 'closed_by' => $userId ?? Auth::id()]);
        $this->events->emit('period.closed', 'gl_period', $period->id, [
            'period' => $period->label(),
            'voucher' => $voucher->voucher_no,
            'profit' => $diff > 0 ? $diff : -$diff,
        ]);

        return $voucher;
    }

    /** 反结账：作废本期结转凭证（及本年年度结转），期间回到 open */
    public function reopenPeriod(int $year, int $month): void
    {
        $period = $this->ensurePeriod($year, $month);
        GlVoucher::where('source_type', 'closing')->where('source_id', $period->id)->update(['status' => 'void']);
        GlVoucher::where('source_type', 'year_end')->where('source_id', $year)->update(['status' => 'void']);
        $period->update(['status' => 'open', 'closed_at' => null, 'closed_by' => null]);
        $this->events->emit('period.reopened', 'gl_period', $period->id, ['period' => $period->label()]);
    }

    /**
     * 年结：把本年利润（4103）余额转入利润分配—未分配利润（4104），并开好下一年度期间。
     */
    public function yearEnd(int $year, ?int $userId = null): ?GlVoucher
    {
        $december = $this->ensurePeriod($year, 12);
        if (! $december->isClosed()) {
            throw new \RuntimeException("{$year} 年 12 月尚未结账，不能年结。");
        }

        $until = Carbon::create($year, 12, 31)->toDateString();
        $balance = $this->balanceOf(self::PROFIT_YEAR, $until); // 借方为正：贷方余额（盈利）为负数

        $voucher = null;
        if (abs($balance) >= 0.005) {
            $profit = -$balance;
            $lines = $profit > 0
                ? [
                    ['account_code' => self::PROFIT_YEAR, 'debit' => $profit, 'credit' => 0, 'memo' => '结转本年利润'],
                    ['account_code' => self::PROFIT_RETAINED, 'debit' => 0, 'credit' => $profit, 'memo' => '本年利润转入'],
                ]
                : [
                    ['account_code' => self::PROFIT_RETAINED, 'debit' => abs($profit), 'credit' => 0, 'memo' => '本年亏损转入'],
                    ['account_code' => self::PROFIT_YEAR, 'debit' => 0, 'credit' => abs($profit), 'memo' => '结转本年亏损'],
                ];

            $voucher = $this->createVoucher([
                'voucher_date' => $until,
                'memo' => "{$year} 年度结转",
                'source_type' => 'year_end',
                'source_id' => $year,
                'allow_closed' => true,
            ], $lines);
        }

        for ($m = 1; $m <= 12; $m++) {
            $this->ensurePeriod($year + 1, $m);
        }

        $this->events->emit('year.closed', 'gl_year', $year, [
            'year' => $year,
            'profit' => $balance,
            'voucher' => $voucher?->voucher_no,
        ]);

        return $voucher;
    }

    /**
     * 业务单据 → 总账 自动补记（幂等）。
     * @return array<string, int> 各单据类型的补记/跳过数量
     */
    public function syncBusinessDocuments(): array
    {
        $result = ['posted' => 0, 'skipped' => 0, 'failed' => 0];

        $run = function (callable $fn) use (&$result) {
            try {
                if ($fn()) {
                    $result['posted']++;
                } else {
                    $result['skipped']++;
                }
            } catch (\Throwable $e) {
                $result['failed']++;
            }
        };

        CustomerInvoice::query()->orderBy('id')->each(function (CustomerInvoice $invoice) use ($run) {
            $run(function () use ($invoice) {
                $total = round((float) $invoice->amount + (float) $invoice->tax_amount, 2);
                if ($total <= 0) {
                    return false;
                }
                $lines = [
                    ['account_code' => self::AR, 'debit' => $total, 'credit' => 0, 'partner_type' => 'customer', 'partner_id' => $invoice->customer_id],
                    ['account_code' => self::REVENUE, 'debit' => 0, 'credit' => round((float) $invoice->amount, 2)],
                ];
                if ((float) $invoice->tax_amount > 0) {
                    $lines[] = ['account_code' => self::VAT_OUT, 'debit' => 0, 'credit' => round((float) $invoice->tax_amount, 2)];
                }
                $this->createVoucher([
                    'voucher_date' => $invoice->invoice_date?->toDateString() ?? now()->toDateString(),
                    'memo' => "销售发票 {$invoice->invoice_no}",
                    'source_type' => 'customer_invoice',
                    'source_id' => $invoice->id,
                ], $lines);

                return true;
            });
        });

        SupplierBill::query()->orderBy('id')->each(function (SupplierBill $bill) use ($run) {
            $run(function () use ($bill) {
                $amount = round((float) $bill->amount, 2);
                if ($amount <= 0) {
                    return false;
                }
                $this->createVoucher([
                    'voucher_date' => $bill->bill_date?->toDateString() ?? now()->toDateString(),
                    'memo' => "采购账单 {$bill->bill_no}",
                    'source_type' => 'supplier_bill',
                    'source_id' => $bill->id,
                ], [
                    ['account_code' => self::RAW, 'debit' => $amount, 'credit' => 0, 'partner_type' => 'supplier', 'partner_id' => $bill->supplier_id],
                    ['account_code' => self::AP, 'debit' => 0, 'credit' => $amount, 'partner_type' => 'supplier', 'partner_id' => $bill->supplier_id],
                ]);

                return true;
            });
        });

        Payment::query()->orderBy('id')->each(function (Payment $payment) use ($run) {
            $run(function () use ($payment) {
                $amount = round((float) $payment->amount, 2);
                if ($amount <= 0) {
                    return false;
                }
                $lines = $payment->direction === 'in'
                    ? [
                        ['account_code' => self::BANK, 'debit' => $amount, 'credit' => 0, 'partner_type' => 'customer', 'partner_id' => $payment->customer_id],
                        ['account_code' => self::AR, 'debit' => 0, 'credit' => $amount, 'partner_type' => 'customer', 'partner_id' => $payment->customer_id],
                    ]
                    : [
                        ['account_code' => self::AP, 'debit' => $amount, 'credit' => 0, 'partner_type' => 'supplier', 'partner_id' => $payment->supplier_id],
                        ['account_code' => self::BANK, 'debit' => 0, 'credit' => $amount, 'partner_type' => 'supplier', 'partner_id' => $payment->supplier_id],
                    ];

                $this->createVoucher([
                    'voucher_date' => $payment->paid_at?->toDateString() ?? now()->toDateString(),
                    'memo' => ($payment->direction === 'in' ? '收款 ' : '付款 ').$payment->payment_no,
                    'source_type' => 'payment',
                    'source_id' => $payment->id,
                ], $lines);

                return true;
            });
        });

        InventoryAdjustment::query()
            ->whereIn('status', ['approved', 'auto_approved'])
            ->orderBy('id')
            ->each(function (InventoryAdjustment $adjustment) use ($run) {
                $run(function () use ($adjustment) {
                    $amount = round(abs((float) $adjustment->amount), 2);
                    if ($amount <= 0) {
                        return false;
                    }
                    $isGain = (float) $adjustment->delta_qty > 0;
                    $lines = $isGain
                        ? [
                            ['account_code' => self::RAW, 'debit' => $amount, 'credit' => 0, 'memo' => '盘盈'],
                            ['account_code' => self::ASSET_LOSS, 'debit' => 0, 'credit' => $amount, 'memo' => '待处理财产损溢'],
                        ]
                        : [
                            ['account_code' => self::ASSET_LOSS, 'debit' => $amount, 'credit' => 0, 'memo' => '待处理财产损溢'],
                            ['account_code' => self::RAW, 'debit' => 0, 'credit' => $amount, 'memo' => '盘亏'],
                        ];

                    $this->createVoucher([
                        'voucher_date' => ($adjustment->approved_at ?? $adjustment->updated_at)?->toDateString() ?? now()->toDateString(),
                        'memo' => "库存调整 {$adjustment->adjustment_no}",
                        'source_type' => 'inventory_adjustment',
                        'source_id' => $adjustment->id,
                    ], $lines);

                    return true;
                });
            });

        return $result;
    }

    /** 期初建账：按当前应收/应付/库存/资金给出平衡的期初凭证 */
    public function createOpeningVoucher(string $date, float $cash, float $bank, float $inventory, float $ar, float $ap, float $capital): GlVoucher
    {
        $lines = [
            ['account_code' => self::CASH, 'debit' => round($cash, 2), 'credit' => 0, 'memo' => '期初余额'],
            ['account_code' => self::BANK, 'debit' => round($bank, 2), 'credit' => 0, 'memo' => '期初余额'],
            ['account_code' => self::RAW, 'debit' => round($inventory, 2), 'credit' => 0, 'memo' => '期初库存'],
            ['account_code' => self::AR, 'debit' => round($ar, 2), 'credit' => 0, 'memo' => '期初应收'],
            ['account_code' => self::AP, 'debit' => 0, 'credit' => round($ap, 2), 'memo' => '期初应付'],
            ['account_code' => '4001', 'debit' => 0, 'credit' => round($capital, 2), 'memo' => '实收资本'],
        ];

        return $this->createVoucher([
            'voucher_date' => $date,
            'memo' => '期初余额建账',
            'source_type' => 'opening',
            'source_id' => 1,
        ], $lines);
    }

    protected function nextVoucherNo(int $year, int $month): string
    {
        $prefix = sprintf('GL-%04d%02d-', $year, $month);
        $seq = GlVoucher::where('period_year', $year)->where('period_month', $month)->count() + 1;
        do {
            $no = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (GlVoucher::where('voucher_no', $no)->exists());

        return $no;
    }
}
