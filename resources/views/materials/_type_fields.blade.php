@php
    $values = $values ?? [];
    $formType = $formType ?? null;
@endphp

@foreach ($types as $type => $definition)
    @php $current = (is_array($values) && isset($values[$type]) && is_array($values[$type])) ? $values[$type] : $values; @endphp
    <div class="col-12 type-fieldset" data-type="{{ $type }}" style="display:none">
        <div class="border rounded p-3 bg-light">
            <div class="fw-semibold mb-2">
                <i class="fa-solid {{ $definition['icon'] }} me-1"></i>{{ $definition['label'] }}属性
                <span class="text-muted small fw-normal ms-2">仅{{ $definition['label'] }}填写，其它类型忽略</span>
            </div>
            <div class="row g-2">
                @foreach ($definition['material_fields'] as $field)
                    <div class="col-md-3">
                        <label class="form-label small mb-0">{{ $field['label'] }}</label>
                        @if (($field['type'] ?? 'text') === 'select')
                            <select name="attributes[{{ $type }}][{{ $field['key'] }}]" class="form-select form-select-sm">
                                <option value="">-</option>
                                @foreach (($field['options'] ?? []) as $optionValue => $optionLabel)
                                    <option value="{{ $optionValue }}" @selected(($current[$field['key']] ?? null) === $optionValue)>
                                        {{ $optionLabel }}
                                    </option>
                                @endforeach
                            </select>
                        @elseif (in_array($field['type'] ?? 'text', ['number', 'int'], true))
                            <input type="number" step="{{ ($field['type'] ?? '') === 'int' ? '1' : '0.001' }}"
                                   name="attributes[{{ $type }}][{{ $field['key'] }}]"
                                   class="form-control form-control-sm"
                                   value="{{ $current[$field['key']] ?? '' }}">
                        @else
                            <input type="text" name="attributes[{{ $type }}][{{ $field['key'] }}]"
                                   class="form-control form-control-sm"
                                   value="{{ $current[$field['key']] ?? '' }}">
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endforeach

@push('scripts')
<script>
    (function () {
        var categoryToType = @json(config('material-types.categories'));
        var fixedType = @json($formType);

        function toggleFields() {
            var select = document.querySelector('select[name="category_code"]');
            var type = fixedType || (select ? categoryToType[(select.value || '').toUpperCase()] : null);

            document.querySelectorAll('.type-fieldset').forEach(function (el) {
                var active = el.dataset.type === type;
                el.style.display = active ? '' : 'none';
                // 隐藏的类型禁用输入，避免同名字段互相覆盖
                el.querySelectorAll('input,select,textarea').forEach(function (input) {
                    input.disabled = ! active;
                });
            });
        }

        var select = document.querySelector('select[name="category_code"]');
        if (select) {
            select.addEventListener('change', toggleFields);
        }
        toggleFields();
    })();
</script>
@endpush
