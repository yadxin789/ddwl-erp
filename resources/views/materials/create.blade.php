@extends('layouts.admin')

@section('title', '新建物料')

@section('content')
<div class="card" style="max-width: 760px;">
    <div class="card-header">新建物料（物料编码自动生成，保存后不可修改）</div>
    <div class="card-body">
        <form method="POST" action="{{ route('materials.store') }}">
            @csrf
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">物料大类 <span class="text-danger">*</span></label>
                    <select name="category_code" class="form-select" required>
                        <option value="">请选择</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->category_code }}" @selected(old('category_code') === $cat->category_code)>
                                {{ $cat->category_code }} {{ $cat->category_name }}
                            </option>
                        @endforeach
                    </select>
                    @error('category_code') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">物料中类</label>
                    <select name="subcategory_code" id="subcategorySelect" class="form-select">
                        <option value="">未细分（中类码 00）</option>
                        @foreach (config('material-coding.subcategory_labels', []) as $subCode => $subLabel)
                            <option value="{{ $subCode }}" data-category="{{ explode('-', $subCode)[0] }}" @selected(old('subcategory_code') === $subCode)>
                                {{ $subCode }} {{ $subLabel }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">料号 = 大类码 + 中类码 + 6 位流水，如 01 01 000001</div>
                    @error('subcategory_code') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">物料名称 <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                    @error('name') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">规格型号 <span class="text-danger">*</span></label>
                    <input type="text" name="spec" class="form-control" value="{{ old('spec') }}" required>
                    @error('spec') <div class="text-danger small">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label">封装</label>
                    <input type="text" name="package" class="form-control" value="{{ old('package') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">单位 <span class="text-danger">*</span></label>
                    <input type="text" name="unit" class="form-control" value="{{ old('unit', 'PCS') }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">成本价（元）</label>
                    <input type="number" name="cost_price" step="0.0001" min="0" class="form-control" value="{{ old('cost_price') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">ROHS状态</label>
                    <select name="rohs_status" class="form-select">
                        <option value="1">ROHS</option>
                        <option value="0">非ROHS</option>
                        <option value="-1">未认证</option>
                    </select>
                </div>
                @include('materials._type_fields', ['values' => old('attributes', []), 'formType' => null])

                <div class="col-12">
                    <label class="form-label">备注</label>
                    <textarea name="remark" class="form-control" rows="2">{{ old('remark') }}</textarea>
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i>保存</button>
                <a href="{{ route('materials.index') }}" class="btn btn-outline-secondary">返回</a>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var category = document.querySelector('select[name="category_code"]');
    var sub = document.getElementById('subcategorySelect');
    if (!category || !sub) { return; }

    function syncOptions() {
        var value = category.value;
        Array.prototype.forEach.call(sub.options, function (option) {
            if (!option.value) { return; }
            var usable = !value || option.dataset.category === value;
            option.hidden = !usable;
            option.disabled = !usable;
        });
        if (sub.selectedOptions[0] && sub.selectedOptions[0].disabled) {
            sub.value = '';
        }
    }

    category.addEventListener('change', syncOptions);
    syncOptions();
})();
</script>
@endpush
