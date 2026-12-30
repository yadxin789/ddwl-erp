<?php

namespace App\Http\Controllers;

use App\Models\Bom\BomQuotation;
use App\Services\BomQuoteService;
use App\Services\BomQuotationService;
use Illuminate\Http\Request;

/**
 * 报价单：列表、详情、审批动作（创建/编辑走 Livewire 编辑器）。
 */
class QuotationController extends Controller
{
    public function __construct(
        protected BomQuotationService $service,
        protected BomQuoteService $quotes
    ) {
    }

    public function index(Request $request)
    {
        $query = BomQuotation::with(['bom.product', 'creator', 'approver'])->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('keyword')) {
            $kw = $request->input('keyword');
            $query->where(fn ($q) => $q->where('quote_no', 'like', "%{$kw}%")
                ->orWhere('customer_name', 'like', "%{$kw}%"));
        }

        $quotations = $query->paginate(20)->withQueryString();
        $counts = BomQuotation::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->all();

        return view('quotations.index', compact('quotations', 'counts'));
    }

    public function show(BomQuotation $quotation)
    {
        $quotation->load(['bom.product', 'creator', 'approver', 'events.actor']);
        $unitCost = $this->quotes->quote($quotation->bom, ['margin' => 0.25])['cost'];

        return view('quotations.show', [
            'quotation' => $quotation,
            'unitCost' => (float) $unitCost,
            'margin' => $quotation->margin((float) $unitCost),
        ]);
    }

    public function submit(BomQuotation $quotation)
    {
        return $this->act(fn () => $this->service->submit($quotation), '已提交审批');
    }

    public function approve(BomQuotation $quotation)
    {
        return $this->act(fn () => $this->service->approve($quotation), '报价单已批准');
    }

    public function reject(Request $request, BomQuotation $quotation)
    {
        return $this->act(fn () => $this->service->reject($quotation, null, $request->input('comment')), '报价单已驳回');
    }

    public function send(BomQuotation $quotation)
    {
        return $this->act(fn () => $this->service->send($quotation), '已发送客户');
    }

    public function accept(BomQuotation $quotation)
    {
        return $this->act(fn () => $this->service->accept($quotation), '客户已接受');
    }

    public function void(Request $request, BomQuotation $quotation)
    {
        return $this->act(fn () => $this->service->void($quotation, null, $request->input('comment')), '报价单已作废');
    }

    private function act(callable $action, string $message)
    {
        try {
            $action();
        } catch (\DomainException $e) {
            return back()->withErrors(['quotation' => $e->getMessage()]);
        }

        return back()->with('success', $message);
    }
}
