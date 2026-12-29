<?php

namespace App\Http\Controllers;

use App\Enums\InspectionStage;
use App\Models\MasterData\Material;
use App\Models\Quality\Defect;
use App\Models\Quality\InspectionRecord;
use App\Models\Quality\InspectionTemplate;
use App\Services\QualityService;
use Illuminate\Http\Request;

class QualityController extends Controller
{
    public function __construct(protected QualityService $service)
    {
    }

    public function templates()
    {
        $templates = InspectionTemplate::orderBy('stage')->paginate(15);

        return view('quality.templates', compact('templates'));
    }

    public function templateStore(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:inspection_templates,code'],
            'name' => ['required', 'string', 'max:128'],
            'stage' => ['required', 'in:' . implode(',', array_column(InspectionStage::cases(), 'value'))],
            'standard' => ['nullable', 'string', 'max:64'],
        ]);
        $this->service->createTemplate($data);

        return back()->with('success', '检验模板已创建。');
    }

    public function inspections(Request $request)
    {
        $records = InspectionRecord::with(['material', 'inspector'])
            ->when($request->stage, fn($q, $s) => $q->where('stage', $s))
            ->orderByDesc('id')->paginate(15);

        return view('quality.inspections', compact('records'));
    }

    /**
     * P1-06 IQC 独立待检台：qc_hold 批次列表（物料/供应商/到货日），按岗位显示自己的检验阶段。
     */
    public function pending()
    {
        $user = auth()->user();
        $stage = $this->service->stageForUser($user);
        $locked = $this->service->isStageLocked($user);
        $batches = $this->service->pendingBatches();

        return view('quality.pending', compact('batches', 'stage', 'locked'));
    }

    public function inspectionCreate()
    {
        $materials = Material::where('status', 1)->orderBy('material_code')->get();
        $user = auth()->user();
        $stage = $this->service->stageForUser($user);
        $locked = $this->service->isStageLocked($user);

        return view('quality.inspection-create', compact('materials', 'stage', 'locked'));
    }

    public function inspectionStore(Request $request)
    {
        $data = $request->validate([
            'stage' => ['required', 'in:' . implode(',', array_column(InspectionStage::cases(), 'value'))],
            'material_id' => ['required', 'exists:materials,id'],
            'sample_qty' => ['required', 'numeric', 'min:0'],
            'qualified_qty' => ['required', 'numeric', 'min:0'],
            'defect_qty' => ['required', 'numeric', 'min:0'],
            'remark' => ['nullable', 'string', 'max:500'],
        ]);

        // P1-06：按岗位锁定阶段，跨阶段录入直接 422（IQC 只能录 IQC，IPQC 只能录 IPQC，FQC 只能录 FQC）
        $lockedStage = $this->service->stageForUser(auth()->user());
        if ($lockedStage !== null && $data['stage'] !== $lockedStage) {
            abort(422, "本岗位只能录入 {$lockedStage} 阶段的检验记录，不能录入 {$data['stage']}");
        }

        $this->service->createInspection($data);

        return redirect()->route('quality.inspections')->with('success', '检验记录已提交。');
    }

    public function defects()
    {
        $defects = Defect::orderBy('code')->paginate(20);

        return view('quality.defects', compact('defects'));
    }

    public function defectStore(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:16', 'unique:defects,code'],
            'name' => ['required', 'string', 'max:128'],
            'category' => ['nullable', 'string', 'max:32'],
        ]);
        $this->service->createDefect($data);

        return back()->with('success', '缺陷代码已添加。');
    }

    /**
     * 纠正措施（CAPA）：登记 → 跟踪 → 关闭，8D 的 A 段闭环。
     */
    public function capas(Request $request)
    {
        $capas = \App\Models\Quality\CorrectiveAction::with('owner')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->orderByDesc('id')->paginate(20)->withQueryString();

        $owners = \App\Models\Organization\User::orderBy('name')->get(['id', 'name']);

        return view('quality.capas', compact('capas', 'owners'));
    }

    public function capaStore(Request $request)
    {
        $data = $request->validate([
            'problem' => ['required', 'string', 'max:500'],
            'root_cause' => ['nullable', 'string', 'max:500'],
            'action' => ['required', 'string', 'max:500'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
        ]);

        $prefix = 'CA-'.now()->format('Ymd').'-';
        $seq = \App\Models\Quality\CorrectiveAction::where('ca_no', 'like', $prefix.'%')->count() + 1;
        do {
            $no = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (\App\Models\Quality\CorrectiveAction::where('ca_no', $no)->exists());

        \App\Models\Quality\CorrectiveAction::create(array_merge($data, [
            'ca_no' => $no,
            'status' => 'open',
        ]));

        return back()->with('success', "纠正措施 {$no} 已登记。");
    }

    public function capaClose(\App\Models\Quality\CorrectiveAction $capa)
    {
        $capa->update(['status' => 'closed']);

        return back()->with('success', "纠正措施 {$capa->ca_no} 已关闭。");
    }
}
