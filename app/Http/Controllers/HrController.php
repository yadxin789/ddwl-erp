<?php

namespace App\Http\Controllers;

use App\Enums\HrLeaveType;
use App\Models\Hr\HrDepartment;
use App\Models\Hr\HrEmployee;
use App\Models\Hr\HrLeave;
use App\Services\HrService;
use Illuminate\Http\Request;

class HrController extends Controller
{
    public function __construct(protected HrService $service)
    {
    }

    public function departments()
    {
        $deps = HrDepartment::orderBy('code')->paginate(20);

        return view('hr.departments', compact('deps'));
    }

    public function departmentStore(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:hr_departments,code'],
            'name' => ['required', 'string', 'max:64'],
            'manager' => ['nullable', 'string', 'max:64'],
        ]);
        $this->service->createDepartment($data);

        return back()->with('success', '部门已添加。');
    }

    public function employees(Request $request)
    {
        $emps = HrEmployee::with('department')
            ->when($request->q, fn($qb, $kw) => $qb->where('name', 'like', "%{$kw}%")->orWhere('emp_no', 'like', "%{$kw}%"))
            ->orderByDesc('id')->paginate(15);
        $deps = HrDepartment::orderBy('code')->get();

        return view('hr.employees', compact('emps', 'deps'));
    }

    public function employeeStore(Request $request)
    {
        $data = $request->validate([
            'emp_no' => ['required', 'string', 'max:32', 'unique:hr_employees,emp_no'],
            'name' => ['required', 'string', 'max:64'],
            'phone' => ['nullable', 'string', 'max:32'],
            'department_id' => ['nullable', 'exists:hr_departments,id'],
            'position' => ['nullable', 'string', 'max:64'],
            'hire_date' => ['nullable', 'date'],
        ]);
        $this->service->createEmployee($data);

        return back()->with('success', '员工已入职。');
    }

    /**
     * 岗位编制（G8）：按岗位统计在岗账号，供行政/管理员核对编制与角色绑定。
     */
    public function positions()
    {
        $positions = \App\Models\Organization\Position::query()
            ->with('department')
            ->withCount('users')
            ->orderBy('pos_code')
            ->get();

        $totalUsers = \App\Models\Organization\User::whereNotNull('position_id')->count();
        $unboundUsers = \App\Models\Organization\User::whereNull('position_id')->count();

        return view('hr.positions', compact('positions', 'totalUsers', 'unboundUsers'));
    }

    /**
     * 考勤：按月查看打卡记录、手工补录；状态按 09:00 / 18:00 自动判定。
     */
    public function attendances(Request $request)
    {
        $month = $request->input('month', now()->format('Y-m'));
        $start = \Illuminate\Support\Carbon::parse($month.'-01')->startOfMonth();

        $records = \App\Models\Hr\HrAttendance::with('employee.department')
            ->whereBetween('work_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->input('employee_id')))
            ->orderByDesc('work_date')->orderBy('employee_id')
            ->paginate(30)->withQueryString();

        $employees = HrEmployee::orderBy('emp_no')->get(['id', 'emp_no', 'name']);

        return view('hr.attendances', compact('records', 'employees', 'month'));
    }

    public function attendanceStore(Request $request)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:hr_employees,id'],
            'work_date' => ['required', 'date'],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i'],
            'leave_type' => ['nullable', 'string', 'max:16'],
        ]);

        $status = 'normal';
        if (! empty($data['leave_type'])) {
            $status = 'leave';
        } elseif (empty($data['check_in'])) {
            $status = 'absent';
        } elseif ($data['check_in'] > '09:00') {
            $status = 'late';
        } elseif (! empty($data['check_out']) && $data['check_out'] < '18:00') {
            $status = 'early';
        }

        \App\Models\Hr\HrAttendance::updateOrCreate(
            ['employee_id' => $data['employee_id'], 'work_date' => $data['work_date']],
            [
                'check_in' => empty($data['check_in']) ? null : $data['work_date'].' '.$data['check_in'].':00',
                'check_out' => empty($data['check_out']) ? null : $data['work_date'].' '.$data['check_out'].':00',
                'status' => $status,
            ]
        );

        return back()->with('success', '考勤记录已保存（状态：'.$status.'）。');
    }

    public function leaves(Request $request)
    {
        $leaves = HrLeave::with('employee')->orderByDesc('id')->paginate(15);
        $emps = HrEmployee::where('status', 'active')->get();

        return view('hr.leaves', compact('leaves', 'emps'));
    }

    public function leaveStore(Request $request)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'exists:hr_employees,id'],
            'type' => ['required', 'in:' . implode(',', array_column(HrLeaveType::cases(), 'value'))],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $this->service->createLeave($data);

        return back()->with('success', '请假申请已提交。');
    }
}
