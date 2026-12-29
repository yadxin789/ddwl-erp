@extends('layouts.admin')

@section('title', '新增凭证')

@section('content')
<div class="card">
    <div class="card-header">新增记账凭证</div>
    <div class="card-body">
        @if ($errors->any())
            <div class="alert alert-danger py-2">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('finance.gl.vouchers.store') }}">
            @csrf
            <div class="row g-2 mb-3">
                <div class="col-md-3">
                    <label class="form-label small">凭证日期</label>
                    <input type="date" name="voucher_date" value="{{ old('voucher_date', now()->toDateString()) }}" class="form-control form-control-sm" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">摘要</label>
                    <input name="memo" value="{{ old('memo') }}" class="form-control form-control-sm" placeholder="如：计提本月工资">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="button" class="btn btn-outline-secondary btn-sm w-100" onclick="addLine()">增加分录行</button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm align-middle" id="line-table">
                    <thead class="table-light">
                        <tr><th style="width:26%">科目</th><th style="width:18%">借方金额</th><th style="width:18%">贷方金额</th><th>分录摘要</th><th style="width:6%"></th></tr>
                    </thead>
                    <tbody></tbody>
                    <tfoot>
                        <tr class="table-light">
                            <th>合计</th>
                            <th class="text-end" id="total-debit">0.00</th>
                            <th class="text-end" id="total-credit">0.00</th>
                            <th colspan="2" id="balance-tip" class="small"></th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="d-flex gap-2">
                <button class="btn btn-primary btn-sm">保存并过账</button>
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('finance.gl.vouchers') }}">返回</a>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
const accountOptions = `@foreach ($accounts as $account)<option value="{{ $account->code }}">{{ $account->code }} {{ $account->name }}</option>@endforeach`;

function addLine() {
    const tbody = document.querySelector('#line-table tbody');
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td><select name="lines[][account_code]" class="form-select form-select-sm" required>${accountOptions}</select></td>
        <td><input type="number" step="0.01" min="0" name="lines[][debit]" class="form-control form-control-sm debit" value=""></td>
        <td><input type="number" step="0.01" min="0" name="lines[][credit]" class="form-control form-control-sm credit" value=""></td>
        <td><input name="lines[][memo]" class="form-control form-control-sm"></td>
        <td><button type="button" class="btn btn-link text-danger btn-sm" onclick="this.closest('tr').remove(); recalc();">×</button></td>`;
    tbody.appendChild(tr);
    tr.querySelectorAll('input').forEach(i => i.addEventListener('input', recalc));
    recalc();
}

function recalc() {
    let d = 0, c = 0;
    document.querySelectorAll('#line-table tbody tr').forEach(tr => {
        d += parseFloat(tr.querySelector('.debit')?.value || 0);
        c += parseFloat(tr.querySelector('.credit')?.value || 0);
    });
    document.getElementById('total-debit').textContent = d.toFixed(2);
    document.getElementById('total-credit').textContent = c.toFixed(2);
    const tip = document.getElementById('balance-tip');
    const diff = (d - c).toFixed(2);
    tip.textContent = Math.abs(diff) < 0.005 ? '借贷平衡' : `差额 ${diff}`;
    tip.className = 'small ' + (Math.abs(diff) < 0.005 ? 'text-success' : 'text-danger');
}

addLine(); addLine();
</script>
@endpush
