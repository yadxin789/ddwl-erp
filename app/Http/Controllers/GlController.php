<?php

namespace App\Http\Controllers;

use App\Models\Finance\GlAccount;
use App\Models\Finance\GlPeriod;
use App\Models\Finance\GlVoucher;
use App\Services\LedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * 总账：科目表、凭证中心、试算平衡、期末结账与年结。
 */
class GlController extends Controller
{
    public function __construct(protected LedgerService $ledger)
    {
    }

    public function accounts()
    {
        $accounts = GlAccount::orderBy('code')->get();

        return view('finance.gl.accounts', compact('accounts'));
    }

    public function accountStore(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:16', 'unique:gl_accounts,code'],
            'name' => ['required', 'string', 'max:64'],
            'category' => ['required', 'in:asset,liability,equity,income,expense'],
            'direction' => ['required', 'in:D,C'],
            'parent_code' => ['nullable', 'string', 'max:16'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);
        $data['is_active'] = true;
        GlAccount::create($data);

        return back()->with('success', '会计科目已新增。');
    }

    public function accountToggle(GlAccount $account)
    {
        $account->update(['is_active' => ! $account->is_active]);

        return back()->with('success', '科目状态已更新。');
    }

    public function vouchers(Request $request)
    {
        $year = (int) $request->input('year', now()->year);
        $month = $request->filled('month') ? (int) $request->input('month') : null;

        $query = GlVoucher::query()->withCount('lines')
            ->where('period_year', $year)
            ->when($month, fn ($q) => $q->where('period_month', $month))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('source_type'), fn ($q) => $q->where('source_type', $request->input('source_type')));

        $vouchers = $query->orderByDesc('voucher_date')->orderByDesc('id')->paginate(20)->withQueryString();
        $sum = (clone $query)->where('status', 'posted')->sum('total_debit');

        return view('finance.gl.vouchers', [
            'vouchers' => $vouchers,
            'year' => $year,
            'month' => $month,
            'postedAmount' => $sum,
        ]);
    }

    public function voucherCreate()
    {
        return view('finance.gl.voucher-form', [
            'accounts' => GlAccount::active()->orderBy('code')->get(),
        ]);
    }

    public function voucherStore(Request $request)
    {
        $data = $request->validate([
            'voucher_date' => ['required', 'date'],
            'memo' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_code' => ['required', 'string'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
        ]);

        $lines = array_map(fn ($row) => [
            'account_code' => $row['account_code'],
            'debit' => (float) ($row['debit'] ?? 0),
            'credit' => (float) ($row['credit'] ?? 0),
            'memo' => $row['memo'] ?? null,
        ], $data['lines']);

        try {
            $voucher = $this->ledger->createVoucher([
                'voucher_date' => $data['voucher_date'],
                'memo' => $data['memo'] ?? '手工凭证',
                'source_type' => 'manual',
            ], $lines);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['lines' => $e->getMessage()]);
        }

        return redirect()->route('finance.gl.vouchers.show', $voucher)->with('success', "凭证 {$voucher->voucher_no} 已保存并过账。");
    }

    public function voucherShow(GlVoucher $voucher)
    {
        $voucher->load('lines');

        return view('finance.gl.voucher-show', compact('voucher'));
    }

    public function voucherPost(GlVoucher $voucher)
    {
        try {
            $this->ledger->post($voucher);
        } catch (\Throwable $e) {
            return back()->withErrors(['voucher' => $e->getMessage()]);
        }

        return back()->with('success', "凭证 {$voucher->voucher_no} 已过账。");
    }

    public function trialBalance(Request $request)
    {
        $year = (int) $request->input('year', now()->year);
        $month = (int) $request->input('month', now()->month);
        $report = $this->ledger->trialBalance($year, $month);
        $period = GlPeriod::where('year', $year)->where('month', $month)->first();

        return view('finance.gl.trial-balance', compact('report', 'year', 'month', 'period'));
    }

    public function periods(Request $request)
    {
        $year = (int) $request->input('year', now()->year);
        for ($m = 1; $m <= 12; $m++) {
            $this->ledger->ensurePeriod($year, $m);
        }
        $periods = GlPeriod::where('year', $year)->orderBy('month')->get();
        $yearEndVoucher = GlVoucher::where('source_type', 'year_end')->where('source_id', $year)->first();

        return view('finance.gl.periods', compact('periods', 'year', 'yearEndVoucher'));
    }

    public function periodClose(Request $request)
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        try {
            $voucher = $this->ledger->closePeriod($data['year'], $data['month']);
        } catch (\Throwable $e) {
            return back()->withErrors(['period' => $e->getMessage()]);
        }

        $msg = $voucher
            ? "{$data['year']}-{$data['month']} 已结账，结转凭证 {$voucher->voucher_no}。"
            : "{$data['year']}-{$data['month']} 已结账（本期无损益发生额）。";

        return back()->with('success', $msg);
    }

    public function periodReopen(Request $request)
    {
        $data = $request->validate([
            'year' => ['required', 'integer'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        try {
            $this->ledger->reopenPeriod($data['year'], $data['month']);
        } catch (\Throwable $e) {
            return back()->withErrors(['period' => $e->getMessage()]);
        }

        return back()->with('success', "{$data['year']}-{$data['month']} 已反结账，可继续记账。");
    }

    public function yearEnd(Request $request)
    {
        $data = $request->validate(['year' => ['required', 'integer', 'min:2000', 'max:2100']]);

        try {
            $voucher = $this->ledger->yearEnd($data['year']);
        } catch (\Throwable $e) {
            return back()->withErrors(['period' => $e->getMessage()]);
        }

        $msg = $voucher
            ? "{$data['year']} 年度结转完成，凭证 {$voucher->voucher_no}。"
            : "{$data['year']} 年度结转完成（本年利润为 0）。";

        return back()->with('success', $msg);
    }

    public function sync()
    {
        $result = $this->ledger->syncBusinessDocuments();

        return back()->with('success', sprintf(
            '业务单据已同步到总账：新增 %d 张，跳过 %d 张，失败 %d 张。',
            $result['posted'], $result['skipped'], $result['failed']
        ));
    }
}
