<?php

namespace Tests\Feature\Finance;

use App\Models\Finance\CustomerInvoice;
use App\Models\Finance\GlPeriod;
use App\Models\Finance\GlVoucher;
use App\Models\Organization\User;
use App\Services\LedgerService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 总账：借贷平衡校验、过账、试算平衡、业务单据自动补记、期末结转、年结。
 */
class GlLedgerTest extends TestCase
{
    use DatabaseTransactions;

    private LedgerService $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = app(LedgerService::class);
        $this->actingAs(User::where('username', '陈静')->firstOrFail());
    }

    private function ensureAccounts(): void
    {
        if (DB::table('gl_accounts')->count() === 0) {
            $this->seed(\Database\Seeders\GlSeeder::class);
        }
    }

    public function test_unbalanced_voucher_is_rejected(): void
    {
        $this->ensureAccounts();

        $this->expectException(\InvalidArgumentException::class);
        $this->ledger->createVoucher(['voucher_date' => '2031-01-05', 'memo' => '不平衡'], [
            ['account_code' => LedgerService::BANK, 'debit' => 1000, 'credit' => 0],
            ['account_code' => LedgerService::REVENUE, 'debit' => 0, 'credit' => 900],
        ]);
    }

    public function test_balanced_voucher_posts_and_trial_balance_is_balanced(): void
    {
        $this->ensureAccounts();

        $voucher = $this->ledger->createVoucher(['voucher_date' => '2031-02-10', 'memo' => '测试收入'], [
            ['account_code' => LedgerService::BANK, 'debit' => 1000, 'credit' => 0],
            ['account_code' => LedgerService::REVENUE, 'debit' => 0, 'credit' => 1000],
        ]);

        $this->assertSame('posted', $voucher->status);
        $this->assertSame(2, $voucher->lines()->count());

        $report = $this->ledger->trialBalance(2031, 2);
        $this->assertTrue($report['balanced']);
        $codes = array_column($report['rows'], 'code');
        $this->assertContains(LedgerService::BANK, $codes);
        $this->assertContains(LedgerService::REVENUE, $codes);
    }

    public function test_customer_invoice_sync_is_idempotent(): void
    {
        $this->ensureAccounts();
        $customerId = (int) DB::table('customers')->value('id');

        $invoice = CustomerInvoice::create([
            'invoice_no' => 'INV-TEST-'.substr((string) uniqid(), -6),
            'customer_id' => $customerId,
            'invoice_date' => '2031-03-12',
            'amount' => 1000,
            'tax_amount' => 130,
            'paid_amount' => 0,
            'status' => 'issued',
        ]);

        $this->ledger->syncBusinessDocuments();
        $first = GlVoucher::where('source_type', 'customer_invoice')->where('source_id', $invoice->id)->count();
        $this->assertSame(1, $first);

        $this->ledger->syncBusinessDocuments();
        $second = GlVoucher::where('source_type', 'customer_invoice')->where('source_id', $invoice->id)->count();
        $this->assertSame(1, $second, '重复同步不应重复记账');

        $voucher = GlVoucher::where('source_type', 'customer_invoice')->where('source_id', $invoice->id)->first();
        $this->assertEquals(1130, (float) $voucher->total_debit);
        $this->assertEquals(1130, (float) $voucher->total_credit);
    }

    public function test_close_period_creates_closing_voucher_and_locks_period(): void
    {
        $this->ensureAccounts();

        $this->ledger->createVoucher(['voucher_date' => '2031-04-08', 'memo' => '测试收入'], [
            ['account_code' => LedgerService::BANK, 'debit' => 5000, 'credit' => 0],
            ['account_code' => LedgerService::REVENUE, 'debit' => 0, 'credit' => 5000],
        ]);
        $this->ledger->createVoucher(['voucher_date' => '2031-04-09', 'memo' => '测试费用'], [
            ['account_code' => '6602', 'debit' => 2000, 'credit' => 0],
            ['account_code' => LedgerService::BANK, 'debit' => 0, 'credit' => 2000],
        ]);

        $closing = $this->ledger->closePeriod(2031, 4);
        $this->assertNotNull($closing);
        $this->assertSame('closing', $closing->source_type);
        $this->assertTrue(GlPeriod::where('year', 2031)->where('month', 4)->where('status', 'closed')->exists());

        // 本年利润 = 收入 5000 - 费用 2000
        $this->assertEquals(-3000, $this->ledger->balanceOf(LedgerService::PROFIT_YEAR, '2031-04-30'));

        $this->expectException(\RuntimeException::class);
        $this->ledger->createVoucher(['voucher_date' => '2031-04-20', 'memo' => '结账后补记'], [
            ['account_code' => LedgerService::BANK, 'debit' => 100, 'credit' => 0],
            ['account_code' => LedgerService::REVENUE, 'debit' => 0, 'credit' => 100],
        ]);
    }

    public function test_year_end_moves_profit_to_retained_earnings_and_opens_next_year(): void
    {
        $this->ensureAccounts();

        $this->ledger->createVoucher(['voucher_date' => '2031-12-05', 'memo' => '测试收入'], [
            ['account_code' => LedgerService::BANK, 'debit' => 8000, 'credit' => 0],
            ['account_code' => LedgerService::REVENUE, 'debit' => 0, 'credit' => 8000],
        ]);
        $this->ledger->closePeriod(2031, 12);

        $voucher = $this->ledger->yearEnd(2031);
        $this->assertNotNull($voucher);
        $this->assertSame('year_end', $voucher->source_type);
        $this->assertEquals(0, (int) round($this->ledger->balanceOf(LedgerService::PROFIT_YEAR, '2031-12-31')));
        $this->assertEquals(-8000, $this->ledger->balanceOf(LedgerService::PROFIT_RETAINED, '2031-12-31'));
        $this->assertSame(12, GlPeriod::where('year', 2032)->count());
    }
}
