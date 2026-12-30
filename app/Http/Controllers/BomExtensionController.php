<?php

namespace App\Http\Controllers;

use App\Exports\BomSheetExport;
use App\Models\Bom\BomAttachment;
use App\Models\Bom\BomEcn;
use App\Models\Bom\BomHeader;
use App\Models\Bom\BomPriceTier;
use App\Models\Bom\BomSnapshot;
use App\Models\MasterData\Material;
use App\Services\BomEcnService;
use App\Services\BomExportService;
use App\Services\BomHealthService;
use App\Services\BomQuoteService;
use App\Services\BomSnapshotService;
use App\Services\BomStructureService;
use App\Support\Barcode39;
use App\Support\MaterialTypeRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * BOM 扩展能力：快照/版本对比、ECN 变更中心、附件文档、报价阶梯、健康检查、标签、导出。
 */
class BomExtensionController extends Controller
{
    public function __construct(
        protected BomSnapshotService $snapshots,
        protected BomEcnService $ecns,
        protected BomQuoteService $quotes,
        protected BomHealthService $health,
        protected BomExportService $export,
        protected BomStructureService $structure
    ) {
    }

    // ─── 快照 / 版本对比 ───

    public function snapshots(BomHeader $bom)
    {
        $snapshots = BomSnapshot::with('creator')
            ->where('bom_header_id', $bom->id)
            ->orderByDesc('id')
            ->paginate(20);

        $current = $this->snapshots->payload($bom);

        return view('bom.snapshots', compact('bom', 'snapshots', 'current'));
    }

    public function snapshotStore(Request $request, BomHeader $bom)
    {
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $this->snapshots->capture($bom, $data['label'] ?? null, $data['note'] ?? null);

        return redirect()->route('bom.snapshots', $bom)->with('success', '已生成快照。');
    }

    public function snapshotCompare(Request $request, BomHeader $bom, BomSnapshot $snapshot)
    {
        abort_unless((int) $snapshot->bom_header_id === (int) $bom->id, 404);

        $to = null;
        if ($request->filled('to')) {
            $to = BomSnapshot::where('bom_header_id', $bom->id)->findOrFail((int) $request->input('to'));
        }

        $diff = $this->snapshots->compare($snapshot, $to, $bom);
        $all = BomSnapshot::where('bom_header_id', $bom->id)->orderByDesc('id')->get();

        return view('bom.snapshot-compare', [
            'bom' => $bom,
            'from' => $snapshot,
            'to' => $to,
            'diff' => $diff,
            'snapshots' => $all,
            'current' => $to ? null : $this->snapshots->payload($bom),
        ]);
    }

    public function snapshotDestroy(BomHeader $bom, BomSnapshot $snapshot)
    {
        abort_unless((int) $snapshot->bom_header_id === (int) $bom->id, 404);
        $snapshot->delete();

        return redirect()->route('bom.snapshots', $bom)->with('success', '快照已删除。');
    }

    // ─── ECN 变更中心 ───

    public function ecns(Request $request)
    {
        $query = BomEcn::with(['bom.product', 'requester'])->orderByDesc('id');
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('keyword')) {
            $kw = $request->input('keyword');
            $query->where(fn ($q) => $q->where('ecn_no', 'like', "%{$kw}%")->orWhere('title', 'like', "%{$kw}%"));
        }

        $ecns = $query->paginate(20)->withQueryString();
        $counts = BomEcn::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->all();
        $boms = BomHeader::with('product')->orderByDesc('id')->limit(200)->get();

        return view('bom.ecns', compact('ecns', 'counts', 'boms'));
    }

    public function ecnStore(Request $request, BomHeader $bom)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:128'],
            'change_type' => ['required', 'string', 'in:design,material,process,quantity'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'impact' => ['nullable', 'string', 'max:1000'],
            'effective_date' => ['nullable', 'date'],
            'item_material_code' => ['nullable', 'string', 'max:64'],
            'item_qty' => ['nullable', 'numeric', 'min:0.0001'],
            'item_action' => ['nullable', 'string', 'in:add,update,remove'],
        ]);

        $items = [];
        if (! empty($data['item_material_code'])) {
            $material = Material::where('material_code', trim($data['item_material_code']))->first();
            if (! $material) {
                return back()->withInput()->withErrors(['item_material_code' => '物料编码不存在']);
            }
            $type = MaterialTypeRegistry::forMaterial($material);
            $items[] = [
                'action' => $data['item_action'] ?? 'update',
                'type' => $type,
                'material_id' => $material->id,
                'material_code' => $material->material_code,
                'qty' => (float) ($data['item_qty'] ?? 1),
                'unit' => $material->unit,
            ];
        }

        $ecn = $this->ecns->create($bom, $data, $items);

        return redirect()->route('bom.ecns.show', $ecn)->with('success', '变更单已创建：'.$ecn->ecn_no);
    }

    public function ecnShow(BomEcn $ecn)
    {
        $ecn->load(['bom.product', 'requester', 'approver', 'events.actor']);
        $materials = Material::where('status', 1)->orderBy('material_code')->limit(500)
            ->get(['id', 'material_code', 'name', 'unit', 'material_type', 'category_code']);

        return view('bom.ecn-show', compact('ecn', 'materials'));
    }

    public function ecnAddItem(Request $request, BomEcn $ecn)
    {
        $data = $request->validate([
            'action' => ['required', 'string', 'in:add,update,remove'],
            'material_code' => ['required', 'string'],
            'qty' => ['nullable', 'numeric', 'min:0'],
            'unit' => ['nullable', 'string', 'max:8'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        if (! in_array($ecn->status, ['draft', 'rejected'], true)) {
            return back()->withErrors(['action' => '仅草稿/驳回状态的变更单可修改明细']);
        }

        $material = Material::where('material_code', trim($data['material_code']))->first();
        if (! $material) {
            return back()->withErrors(['material_code' => '物料编码不存在']);
        }

        $items = (array) $ecn->items;
        $items[] = [
            'action' => $data['action'],
            'type' => MaterialTypeRegistry::forMaterial($material),
            'material_id' => $material->id,
            'material_code' => $material->material_code,
            'qty' => (float) ($data['qty'] ?? 1),
            'unit' => ($data['unit'] ?? null) ?: $material->unit,
            'remark' => $data['remark'] ?? null,
        ];
        $ecn->update(['items' => $items]);
        $this->ecns->log($ecn, 'commented', '追加变更明细：'.$material->material_code);

        return back()->with('success', '变更明细已追加。');
    }

    public function ecnRemoveItem(Request $request, BomEcn $ecn)
    {
        $index = (int) $request->input('index', -1);
        $items = (array) $ecn->items;
        if (! array_key_exists($index, $items)) {
            return back()->withErrors(['index' => '明细不存在']);
        }
        if (! in_array($ecn->status, ['draft', 'rejected'], true)) {
            return back()->withErrors(['index' => '仅草稿/驳回状态可修改明细']);
        }

        array_splice($items, $index, 1);
        $ecn->update(['items' => $items]);

        return back()->with('success', '变更明细已移除。');
    }

    public function ecnSubmit(BomEcn $ecn)
    {
        return $this->ecnAction(fn () => $this->ecns->submit($ecn), '已提交审批');
    }

    public function ecnApprove(BomEcn $ecn)
    {
        return $this->ecnAction(fn () => $this->ecns->approve($ecn), '已批准');
    }

    public function ecnReject(Request $request, BomEcn $ecn)
    {
        return $this->ecnAction(fn () => $this->ecns->reject($ecn, null, $request->input('comment')), '已驳回');
    }

    public function ecnApply(BomEcn $ecn)
    {
        try {
            $result = $this->ecns->apply($ecn);
        } catch (\DomainException $e) {
            return back()->withErrors(['ecn' => $e->getMessage()]);
        }

        $msg = "变更已应用到 BOM：{$result['applied']} 行生效，版本 {$result['version']}";
        if ($result['skipped']) {
            $msg .= '，'.count($result['skipped']).' 行跳过';
        }

        return redirect()->route('bom.ecns.show', $ecn)->with('success', $msg);
    }

    public function ecnClose(Request $request, BomEcn $ecn)
    {
        return $this->ecnAction(fn () => $this->ecns->close($ecn, null, $request->input('comment')), '已关闭');
    }

    private function ecnAction(callable $action, string $message)
    {
        try {
            $action();
        } catch (\DomainException $e) {
            return back()->withErrors(['ecn' => $e->getMessage()]);
        }

        return back()->with('success', $message);
    }

    // ─── 附件 / 文档中心 ───

    public function attachments(BomHeader $bom)
    {
        $attachments = BomAttachment::with('uploader')
            ->where('bom_header_id', $bom->id)
            ->orderByDesc('id')
            ->get();

        return view('bom.attachments', compact('bom', 'attachments'));
    }

    public function attachmentStore(Request $request, BomHeader $bom)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:128'],
            'category' => ['required', 'string', 'in:drawing,spec,cert,other'],
            'file' => ['required', 'file', 'max:20480'],
            'bom_ecn_id' => ['nullable', 'integer'],
        ]);

        $file = $request->file('file');
        $path = $file->store('bom/'.$bom->id, 'local');

        BomAttachment::create([
            'bom_header_id' => $bom->id,
            'bom_ecn_id' => $data['bom_ecn_id'] ?? null,
            'category' => $data['category'],
            'title' => $data['title'],
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => auth()->id(),
        ]);

        return redirect()->route('bom.attachments', $bom)->with('success', '附件已上传。');
    }

    public function attachmentDownload(BomAttachment $attachment)
    {
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    public function attachmentDestroy(BomHeader $bom, BomAttachment $attachment)
    {
        abort_unless((int) $attachment->bom_header_id === (int) $bom->id, 404);
        Storage::disk('local')->delete($attachment->path);
        $attachment->delete();

        return redirect()->route('bom.attachments', $bom)->with('success', '附件已删除。');
    }

    // ─── 报价阶梯 ───

    public function priceTiers(Request $request, BomHeader $bom)
    {
        $tiers = $this->quotes->tiers($bom);
        $type = $request->input('type') === 'material' ? 'material' : 'bom';

        $opts = [
            'labor_minutes' => $request->input('labor_minutes', 0),
            'labor_rate' => $request->input('labor_rate', 0),
            'overhead_rate' => $request->input('overhead_rate', BomQuoteService::DEFAULTS['overhead_rate']),
            'scrap_rate' => $request->input('scrap_rate', BomQuoteService::DEFAULTS['scrap_rate']),
            'margin' => $request->input('margin', BomQuoteService::DEFAULTS['margin']),
        ];
        $quote = $this->quotes->quote($bom, $opts);
        $suggestions = $this->quotes->suggestTiers($quote);
        $materials = Material::where('status', 1)->orderBy('material_code')->limit(300)
            ->get(['id', 'material_code', 'name', 'unit']);

        return view('bom.price-tiers', compact('bom', 'tiers', 'type', 'quote', 'suggestions', 'materials'));
    }

    public function priceTierStore(Request $request, BomHeader $bom)
    {
        $data = $request->validate([
            'tier_type' => ['required', 'string', 'in:qty,customer'],
            'customer_name' => ['nullable', 'string', 'max:128'],
            'min_qty' => ['required', 'numeric', 'min:0'],
            'max_qty' => ['nullable', 'numeric', 'gte:min_qty'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        BomPriceTier::create($data + [
            'bom_header_id' => $bom->id,
            'currency' => 'CNY',
        ]);

        return redirect()->route('bom.price-tiers', $bom)->with('success', '报价阶梯已保存。');
    }

    public function priceTierAuto(Request $request, BomHeader $bom)
    {
        $quote = $this->quotes->quote($bom, $request->only(['labor_minutes', 'labor_rate', 'overhead_rate', 'scrap_rate', 'margin']));
        $count = 0;
        foreach ($this->quotes->suggestTiers($quote) as $tier) {
            BomPriceTier::create([
                'bom_header_id' => $bom->id,
                'tier_type' => 'qty',
                'min_qty' => $tier['min_qty'],
                'max_qty' => $tier['max_qty'],
                'unit_price' => $tier['unit_price'],
                'currency' => 'CNY',
                'remark' => '按成本自动生成（加成 '.$tier['markup'].'）',
            ]);
            $count++;
        }

        return redirect()->route('bom.price-tiers', $bom)->with('success', "已生成 {$count} 档建议阶梯价。");
    }

    public function priceTierDestroy(BomHeader $bom, BomPriceTier $tier)
    {
        abort_unless((int) $tier->bom_header_id === (int) $bom->id, 404);
        $tier->delete();

        return redirect()->route('bom.price-tiers', $bom)->with('success', '阶梯价已删除。');
    }

    // ─── 健康检查 ───

    public function health(BomHeader $bom)
    {
        $issues = $this->health->issues($bom);
        $summary = $this->health->summary($issues);

        return view('bom.health', compact('bom', 'issues', 'summary'));
    }

    // ─── 条码标签 ───

    public function labels(Request $request)
    {
        $ids = array_filter((array) $request->input('material_ids', []), fn ($v) => (int) $v > 0);
        if (! $ids && $request->filled('material_code')) {
            $ids = Material::whereIn('material_code', array_map('trim', explode(',', (string) $request->input('material_code'))))
                ->pluck('id')->all();
        }

        $materials = $ids
            ? Material::whereIn('id', $ids)->orderBy('material_code')->get()
            : Material::where('status', 1)->orderBy('material_code')->limit(100)->get(['id', 'material_code', 'name', 'spec', 'unit']);

        $copies = min(max((int) $request->input('copies', 2), 1), 50);
        $codeInput = trim((string) $request->input('print_text', ''));

        $labels = [];
        foreach ($materials as $material) {
            $text = $codeInput !== '' ? $codeInput : $material->material_code;
            $labels[] = [
                'material' => $material,
                'code' => $text,
                'svg' => Barcode39::svg($text, 52, 1.8),
            ];
        }

        return view('bom.labels', compact('labels', 'materials', 'copies', 'codeInput'));
    }

    // ─── 导出 ───

    public function exportExcel(BomHeader $bom)
    {
        $fileName = 'BOM-'.$bom->bom_code.'-'.$bom->version.'.xlsx';

        return Excel::download(
            new BomSheetExport($this->export->rows($bom), $this->export->headings()),
            $fileName
        );
    }

    public function printView(BomHeader $bom)
    {
        return view('bom.print', ['summary' => $this->export->summary($bom), 'bom' => $bom]);
    }
}
