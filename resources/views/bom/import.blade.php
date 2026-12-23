@extends('layouts.admin')

@section('title', 'BOM 导入')

@section('content')
@if ($errors->any())
    <div class="alert alert-danger py-2">
        @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
    </div>
@endif

<div class="card">
    <div class="card-header">从设计软件导入 BOM</div>
    <div class="card-body">
        <form method="POST" action="{{ route('bom.import.upload') }}" enctype="multipart/form-data" class="row g-3">
            @csrf

            <div class="col-md-6">
                <label class="form-label">BOM 文件 <span class="text-danger">*</span></label>
                <input type="file" name="file" class="form-control" accept=".xls,.xlsx,.csv" required>
                <div class="form-text">
                    支持 Altium Designer、KiCad、OrCAD / Allegro、PADS、立创 EDA、SolidWorks / ProE / UG 导出的
                    Excel 或 CSV，也支持通用 Excel（表头自动识别）。
                </div>
            </div>

            <div class="col-md-6">
                <label class="form-label">目标成品 / 半成品 <span class="text-danger">*</span></label>
                <select name="product_material_id" class="form-select" required>
                    <option value="">请选择产品料号</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected(old('product_material_id') == $product->id)>
                            {{ $product->material_code }} — {{ $product->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">设计软件</label>
                <select name="profile_key" class="form-select">
                    <option value="">自动识别（推荐）</option>
                    @foreach ($profiles as $key => $label)
                        <option value="{{ $key }}" @selected(old('profile_key') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <div class="form-text">系统按表头特征识别来源软件；识别不准时可手动指定。</div>
            </div>

            <div class="col-md-6">
                <label class="form-label">物料类型归属</label>
                <select name="type_hint" class="form-select">
                    <option value="">按文件内容自动判断（推荐）</option>
                    @foreach ($types as $type => $label)
                        <option value="{{ $type }}" @selected(old('type_hint') === $type)>{{ $label }}</option>
                    @endforeach
                </select>
                <div class="form-text">电子 BOM 自动归电子料，结构 BOM 自动归结构件；混合表逐行判断。</div>
            </div>

            <div class="col-12">
                <div class="border rounded p-3 bg-light">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="fw-semibold"><i class="fa-solid fa-sliders me-1"></i>手动列映射（可选）</div>
                        <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#advancedMap">
                            展开 / 收起
                        </button>
                    </div>
                    <div class="collapse mt-2" id="advancedMap">
                        <div class="row g-2">
                            <div class="col-md-3">
                                <label class="form-label small mb-0">物料编码列</label>
                                <input type="text" name="material_code_column" class="form-control form-control-sm" placeholder="如 物料编码">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-0">名称 / 值 列</label>
                                <input type="text" name="name_column" class="form-control form-control-sm" placeholder="如 Comment / Value">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-0">规格 / 描述列</label>
                                <input type="text" name="spec_column" class="form-control form-control-sm" placeholder="如 Description">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-0">MPN 列</label>
                                <input type="text" name="mpn_column" class="form-control form-control-sm" placeholder="如 Manufacturer Part Number 1">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-0">数量列</label>
                                <input type="text" name="qty_column" class="form-control form-control-sm" placeholder="如 Quantity">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-0">位号列</label>
                                <input type="text" name="refdes_column" class="form-control form-control-sm" placeholder="如 Designator">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-0">制造商列</label>
                                <input type="text" name="manufacturer_column" class="form-control form-control-sm" placeholder="如 Manufacturer 1">
                            </div>
                        </div>
                        <div class="form-text mt-2">留空即使用自动识别的列；只有个别列识别错误时才需要填写。</div>
                    </div>
                </div>
            </div>

            <div class="col-12 d-flex gap-2">
                <button class="btn btn-primary"><i class="fa-solid fa-upload me-1"></i>上传并解析</button>
                <a href="{{ route('bom.index') }}" class="btn btn-outline-secondary">返回 BOM 列表</a>
            </div>
        </form>
    </div>
</div>

<div class="card mt-3">
    <div class="card-header">导入规则</div>
    <div class="card-body small text-muted">
        <ul class="mb-0">
            <li>同一份 BOM 的不同类型物料分别写入「电子料 / 结构件 / 电路板 / 包材 / 辅料 / 组件」六张明细表，用 BOM 编码 + 产品编码关联。</li>
            <li>导入时按物料编码 → MPN → 图号 → 名称+规格 的顺序匹配内部料号。</li>
            <li>匹配不到的物料会在确认导入时自动建档（状态为待审核），由研发 / 仓库负责人在「物料待审核」中审批。</li>
            <li>BOM 审核通过时系统自动检查库存齐套情况，并通知仓库补充库存卡。</li>
        </ul>
    </div>
</div>
@endsection
