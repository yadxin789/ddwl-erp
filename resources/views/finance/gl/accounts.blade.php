@extends('layouts.admin')

@section('title', '会计科目')

@section('content')
<div class="row g-3">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>会计科目（共 {{ $accounts->count() }} 个）</span>
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('finance.gl.vouchers') }}">凭证中心</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>科目编码</th><th>名称</th><th>类别</th><th>方向</th><th>状态</th><th class="text-end">操作</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($accounts->groupBy('category') as $category => $group)
                            <tr class="table-secondary"><td colspan="6" class="fw-semibold">{{ $group->first()->categoryLabel() }}</td></tr>
                            @foreach ($group as $account)
                                <tr>
                                    <td class="font-monospace">{{ $account->code }}</td>
                                    <td>{{ $account->name }}</td>
                                    <td>{{ $account->categoryLabel() }}</td>
                                    <td>{{ $account->direction === 'D' ? '借' : '贷' }}</td>
                                    <td>
                                        @if ($account->is_active)
                                            <span class="badge bg-success">启用</span>
                                        @else
                                            <span class="badge bg-secondary">停用</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('finance.gl.accounts.toggle', $account) }}" class="d-inline">
                                            @csrf
                                            <button class="btn btn-outline-secondary btn-sm">{{ $account->is_active ? '停用' : '启用' }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">新增科目</div>
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger py-2 small">{{ $errors->first() }}</div>
                @endif
                <form method="POST" action="{{ route('finance.gl.accounts.store') }}">
                    @csrf
                    <div class="mb-2"><label class="form-label small">科目编码</label><input name="code" class="form-control form-control-sm" required></div>
                    <div class="mb-2"><label class="form-label small">科目名称</label><input name="name" class="form-control form-control-sm" required></div>
                    <div class="mb-2"><label class="form-label small">类别</label>
                        <select name="category" class="form-select form-select-sm">
                            @foreach (\App\Models\Finance\GlAccount::CATEGORIES as $k => $v)
                                <option value="{{ $k }}">{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2"><label class="form-label small">余额方向</label>
                        <select name="direction" class="form-select form-select-sm"><option value="D">借</option><option value="C">贷</option></select>
                    </div>
                    <div class="mb-2"><label class="form-label small">上级科目</label><input name="parent_code" class="form-control form-control-sm"></div>
                    <button class="btn btn-primary btn-sm w-100">保存</button>
                </form>
            </div>
        </div>
        <div class="card mt-3">
            <div class="card-body small text-muted">
                科目表是总账的唯一口径来源：凭证分录只能引用这里的编码。新增科目后即可在凭证中心使用。
            </div>
        </div>
    </div>
</div>
@endsection
