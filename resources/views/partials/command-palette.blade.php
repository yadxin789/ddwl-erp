@auth
<div class="modal fade" id="commandPalette" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2">
                <input id="cp-input" class="form-control border-0 shadow-none" autocomplete="off"
                       placeholder="搜索物料 / BOM / 供应商 / 客户 / 订单…（↑↓ 选择，Enter 打开）">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="关闭"></button>
            </div>
            <div class="modal-body p-0">
                <div id="cp-results" class="list-group list-group-flush" style="max-height: 60vh; overflow-y: auto;"></div>
                <div id="cp-hint" class="text-center text-muted small py-4">输入关键词开始搜索，或按 Enter 查看全部结果</div>
            </div>
            <div class="modal-footer py-2 small text-muted d-flex justify-content-between">
                <span>Ctrl / ⌘ + K 打开 · Esc 关闭</span>
                <a href="{{ route('search.index') }}" class="text-decoration-none">进入搜索页</a>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const modalEl = document.getElementById('commandPalette');
    if (!modalEl) return;
    const modal = new bootstrap.Modal(modalEl);
    const input = document.getElementById('cp-input');
    const results = document.getElementById('cp-results');
    const hint = document.getElementById('cp-hint');
    let items = [];
    let active = -1;
    let timer = null;

    function open() {
        modal.show();
        setTimeout(() => input.focus(), 150);
    }

    document.getElementById('commandPaletteBtn')?.addEventListener('click', open);
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            open();
        }
    });
    modalEl.addEventListener('shown.bs.modal', () => input.focus());
    modalEl.addEventListener('hidden.bs.modal', function () {
        input.value = '';
        results.innerHTML = '';
        items = [];
        active = -1;
        hint.style.display = '';
    });

    function render() {
        results.innerHTML = '';
        if (!items.length) {
            hint.style.display = '';
            hint.textContent = input.value.trim() === '' ? '输入关键词开始搜索，或按 Enter 查看全部结果' : '没有匹配结果';
            return;
        }
        hint.style.display = 'none';
        items.forEach(function (item, index) {
            const el = document.createElement('a');
            el.href = item.url || '#';
            el.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center' + (index === active ? ' active' : '');
            el.innerHTML = '<span><i class="fa-solid ' + item.icon + ' me-2 text-muted"></i>'
                + '<span class="fw-semibold"></span> <span class="text-muted small ms-1"></span></span>'
                + '<span class="badge bg-light text-dark border"></span>';
            el.querySelectorAll('span.fw-semibold')[0].textContent = item.title;
            el.querySelectorAll('span.text-muted.small')[0].textContent = item.subtitle || '';
            el.querySelectorAll('span.badge')[0].textContent = item.group;
            results.appendChild(el);
        });
    }

    function search() {
        const q = input.value.trim();
        if (q === '') { items = []; render(); return; }
        fetch('{{ route('search.quick') }}?q=' + encodeURIComponent(q), {headers: {'Accept': 'application/json'}})
            .then(r => r.json())
            .then(function (data) {
                items = data.flat || [];
                active = items.length ? 0 : -1;
                render();
            })
            .catch(function () { items = []; render(); });
    }

    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(search, 220);
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown' && items.length) {
            e.preventDefault();
            active = (active + 1) % items.length;
            render();
        } else if (e.key === 'ArrowUp' && items.length) {
            e.preventDefault();
            active = (active - 1 + items.length) % items.length;
            render();
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (active >= 0 && items[active] && items[active].url) {
                window.location.href = items[active].url;
            } else {
                window.location.href = '{{ route('search.index') }}?q=' + encodeURIComponent(input.value.trim());
            }
        }
    });
})();
</script>
@endauth
