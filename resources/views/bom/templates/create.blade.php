@extends('layouts.admin')

@section('title', '从 BOM 生成项目模板')

@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>从现有 BOM 抽取项目模板</span>
        <a href="{{ route('bom.templates.index') }}" class="btn btn-sm btn-outline-secondary">返回</a>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('bom.templates.store') }}" class="row g-3">
            @csrf
            <div class="col-md-6">
                <label class="form-label">来源 BOM <span class="text-danger">*</span></label>
                <select name="bom_id" class="form-select @error('bom_id') is-invalid @enderror" required>
                    <option value="">请选择</option>
                    @foreach ($boms as $bom)
                        <option value="{{ $bom->id }}" @selected(old('bom_id') == $bom->id)>
                            {{ $bom->bom_code }} / {{ $bom->version }} — {{ $bom->product->name ?? '' }}
                        </option>
                    @endforeach
                </select>
                @error('bom_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label class="form-label">模板名称 <span class="text-danger">*</span></label>
                <input name="name" value="{{ old('name') }}" class="form-control @error('name') is-invalid @enderror"
                       maxlength="128" placeholder="如：8 位 MCU 控制板标准 BOM" required>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">模板编码</label>
                <input name="code" value="{{ old('code') }}" class="form-control @error('code') is-invalid @enderror"
                       maxlength="32" placeholder="留空自动生成 BT-001">
                @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3">
                <label class="form-label">产品类别</label>
                <input name="product_category" value="{{ old('product_category') }}" class="form-control" maxlength="64" placeholder="如：小家电控制板">
            </div>
            <div class="col-md-6">
                <label class="form-label">说明</label>
                <input name="description" value="{{ old('description') }}" class="form-control" maxlength="255">
            </div>
            <div class="col-12">
                <div class="alert alert-light border small mb-0">
                    模板会记录来源 BOM 的每一行物料（物料编码、用量、损耗、位号、备注），生成新 BOM 时只按物料编码重新绑定，
                    失效物料自动跳过并提示。模板与来源 BOM 解耦，后续修改来源 BOM 不影响已生成模板。
                </div>
            </div>
            <div class="col-12">
                <button class="btn btn-primary">生成模板</button>
            </div>
        </form>
    </div>
</div>
@endsection
