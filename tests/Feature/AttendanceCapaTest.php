<?php

namespace Tests\Feature;

use App\Models\Hr\HrAttendance;
use App\Models\Organization\User;
use App\Models\Quality\CorrectiveAction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 考勤补录（迟到/缺勤判定）与 CAPA 登记/关闭。
 */
class AttendanceCapaTest extends TestCase
{
    use DatabaseTransactions;

    private function makeEmployee(): int
    {
        $id = (int) DB::table('hr_employees')->value('id');
        if ($id) {
            return $id;
        }

        return (int) DB::table('hr_employees')->insertGetId([
            'emp_no' => 'EMP-T-'.substr((string) uniqid(), -5),
            'name' => '测试员工',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_attendance_late_detection_and_page_access(): void
    {
        $this->actingAs(User::where('username', '李娜')->firstOrFail());
        $employeeId = $this->makeEmployee();
        $date = '2031-05-06';

        $this->post(route('hr.attendances.store'), [
            'employee_id' => $employeeId,
            'work_date' => $date,
            'check_in' => '09:35',
            'check_out' => '18:10',
        ])->assertRedirect();

        $record = HrAttendance::where('employee_id', $employeeId)->where('work_date', $date)->first();
        $this->assertNotNull($record);
        $this->assertSame('late', $record->status);

        $this->get(route('hr.attendances', ['month' => '2031-05']))->assertOk()->assertSee('考勤');
    }

    public function test_capa_can_be_reported_and_closed(): void
    {
        $this->actingAs(User::where('username', '周九')->firstOrFail());

        $this->post(route('quality.capas.store'), [
            'problem' => '来料批次焊盘氧化',
            'root_cause' => '供应商存储环境湿度超标',
            'action' => '要求供应商增加干燥剂并复检',
            'due_date' => '2031-06-30',
        ])->assertRedirect();

        $capa = CorrectiveAction::orderByDesc('id')->first();
        $this->assertNotNull($capa);
        $this->assertSame('open', $capa->status);

        $this->post(route('quality.capas.close', $capa))->assertRedirect();
        $this->assertSame('closed', $capa->fresh()->status);

        $this->get(route('quality.capas'))->assertOk()->assertSee($capa->ca_no);
    }
}
