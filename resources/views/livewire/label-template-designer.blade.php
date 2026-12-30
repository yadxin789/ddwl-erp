@php($font = $fontSize . 'px')
<div>
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="fa-solid fa-tags me-2"></i>标签模板设计器</span>
            <div class="d-flex gap-2">
                <a href="{{ route('materials.labels') }}" class="btn btn-sm btn-outline-secondary">去打印</a>
                <button wire:click="resetNew" class="btn btn-sm btn-outline-primary">新建模板</button>
            </div>
        </div>
        <div class="card-body py-2">
            @if ($flash)<div class="alert alert-success py-1 px-2 small mb-2">{{ $flash }}</div>@endif
            @if ($error)<div class="alert alert-danger py-1 px-2 small mb-2">{{ $error }}</div>@endif
            <div class="text-muted small">
                模板决定标签尺寸、每行张数与显示字段；码制支持 Code 39、二维码或两者同时打印。
                二维码内容可用占位符 <code>@{{code}}</code>、<code>@{{name}}</code>、<code>@{{spec}}</code>、<code>@{{date}}</code>、<code>@{{lot}}</code>。
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header">模板参数</div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label small mb-1">模板名称</label>
                            <input wire:model.blur="name" class="form-control form-control-sm">
                            @error('name')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1">宽 mm</label>
                            <input wire:model.blur="widthMm" type="number" step="0.5" class="form-control form-control-sm">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1">高 mm</label>
                            <input wire:model.blur="heightMm" type="number" step="0.5" class="form-control form-control-sm">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1">每行张数</label>
                            <input wire:model.blur="perRow" type="number" min="1" max="6" class="form-control form-control-sm">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">码制</label>
                            <select wire:model.live="codeType" class="form-select form-select-sm">
                                @foreach (\App\Models\Bom\LabelTemplate::CODE_TYPES as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">字号 px</label>
                            <input wire:model.blur="fontSize" type="number" min="7" max="16" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <label class="form-label small mb-1">二维码内容模板</label>
                            <input wire:model.blur="qrContent" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" wire:model.live="showName" id="sw-name"><label class="form-check-label small" for="sw-name">显示名称</label></div>
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" wire:model.live="showSpec" id="sw-spec"><label class="form-check-label small" for="sw-spec">显示规格</label></div>
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" wire:model.live="showUnit" id="sw-unit"><label class="form-check-label small" for="sw-unit">显示单位</label></div>
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" wire:model.live="showDate" id="sw-date"><label class="form-check-label small" for="sw-date">显示日期</label></div>
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" wire:model.live="showLot" id="sw-lot"><label class="form-check-label small" for="sw-lot">显示批次</label></div>
                        </div>
                        <div class="col-12 d-flex gap-2">
                            <button wire:click="save" class="btn btn-sm btn-primary flex-fill">保存模板</button>
                            @if ($templateId)
                                <button wire:click="setDefault" class="btn btn-sm btn-outline-primary">设为默认</button>
                                <button wire:click="destroy" wire:confirm="删除该模板？" class="btn btn-sm btn-outline-danger">删除</button>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">已有模板（{{ $templates->count() }}）</div>
                <div class="list-group list-group-flush">
                    @forelse ($templates as $item)
                        <a href="{{ route('labels.templates.edit', $item) }}"
                           class="list-group-item list-group-item-action d-flex justify-content-between align-items-center {{ $templateId === $item->id ? 'active' : '' }}">
                            <span>
                                {{ $item->name }}
                                <span class="small {{ $templateId === $item->id ? 'text-white-50' : 'text-muted' }}">
                                    {{ $item->width_mm }}×{{ $item->height_mm }}mm · {{ $item->codeTypeLabel() }}
                                </span>
                            </span>
                            @if ($item->is_default)<span class="badge bg-success">默认</span>@endif
                        </a>
                    @empty
                        <div class="list-group-item text-muted small">还没有模板，右侧参数保存后即为第一个模板</div>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between">
                    <span>实时预览（样例物料）</span>
                    <span class="text-muted small">{{ $widthMm }}×{{ $heightMm }} mm · 每行 {{ $perRow }} 张</span>
                </div>
                <div class="card-body bg-light">
                    <div class="d-flex flex-wrap gap-2" style="--label-w: {{ $widthMm }}mm; --label-h: {{ $heightMm }}mm;">
                        @foreach ($previews as $preview)
                            <div class="bg-white border rounded p-1 d-flex flex-column justify-content-between"
                                 style="width: {{ $widthMm }}mm; height: {{ $heightMm }}mm; font-size: {{ $font }}; overflow: hidden;">
                                @if ($showName)
                                    <div class="text-truncate fw-semibold" style="line-height:1.2">{{ $preview['material']->name }}</div>
                                @endif
                                @if ($showSpec)
                                    <div class="text-truncate text-muted" style="line-height:1.1">{{ $preview['material']->spec }}</div>
                                @endif
                                <div class="d-flex align-items-center justify-content-between gap-1" style="flex:1; min-height:0">
                                    @if ($preview['qr'])
                                        <div style="max-width:45%; max-height:100%">{!! $preview['qr'] !!}</div>
                                    @endif
                                    @if ($preview['code39'])
                                        <div class="text-truncate" style="flex:1; max-height:100%">{!! $preview['code39'] !!}</div>
                                    @endif
                                </div>
                                <div class="d-flex justify-content-between text-muted" style="line-height:1.1">
                                    <span>{{ $showUnit ? '单位 '.$preview['material']->unit : '' }}</span>
                                    <span>{{ $showDate ? now()->format('Y-m-d') : ($showLot ? 'LOT-DEMO' : '') }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="text-muted small mt-2">
                        预览按毫米尺寸真实渲染；打印时按 A4 页面自动分页，1:1 输出。
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
