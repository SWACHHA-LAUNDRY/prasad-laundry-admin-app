<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeDailyAttendance;
use App\Models\EmployeeDailyPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LabourController extends Controller
{
    public function employees()
    {
        return view('admin.labour.employees', [
            'employees' => Employee::orderBy('name')->get(),
        ]);
    }

    public function storeEmployee(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'phone' => 'nullable|string',
            'department' => 'nullable|string',
            'basic_labour_rate' => 'required|numeric|min:0',
            'join_date' => 'nullable|date',
        ]);
        Employee::create($data + ['is_active' => true]);

        return back()->with('success', 'Employee saved');
    }

    public function sheet(Request $request)
    {
        $date = $request->get('date', now()->toDateString());
        $employees = Employee::where('is_active', true)->orderBy('name')->get();
        $attendance = EmployeeDailyAttendance::whereDate('work_date', $date)->get()->keyBy('employee_id');
        $advances = EmployeeAdvance::whereDate('work_date', $date)->get()->groupBy('employee_id');
        $payments = EmployeeDailyPayment::whereDate('work_date', $date)->get()->keyBy('employee_id');

        return view('admin.labour.sheet', compact('date', 'employees', 'attendance', 'advances', 'payments'));
    }

    public function saveAttendance(Request $request)
    {
        $data = $request->validate([
            'work_date' => 'required|date',
            'rows' => 'required|array',
            'rows.*.employee_id' => 'required|exists:employees,id',
            'rows.*.status' => 'required|in:present,half_day,absent',
        ]);

        foreach ($data['rows'] as $row) {
            $employee = Employee::find($row['employee_id']);
            $factor = match ($row['status']) {
                'present' => 1.0,
                'half_day' => 0.5,
                default => 0.0,
            };
            EmployeeDailyAttendance::updateOrCreate(
                ['employee_id' => $employee->id, 'work_date' => $data['work_date']],
                [
                    'status' => $row['status'],
                    'day_factor' => $factor,
                    'day_payable' => round($employee->basic_labour_rate * $factor, 2),
                ]
            );
        }

        return back()->with('success', 'Attendance saved');
    }

    public function saveAdvance(Request $request)
    {
        $data = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'work_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'note' => 'nullable|string',
        ]);

        EmployeeAdvance::create($data + ['created_by' => $request->user()->id]);

        return back()->with('success', 'Advance recorded');
    }

    public function nominatePay(Request $request)
    {
        $data = $request->validate([
            'work_date' => 'required|date',
            'rows' => 'required|array',
            'rows.*.employee_id' => 'required|exists:employees,id',
            'rows.*.paid_amount' => 'required|numeric|min:0',
            'rows.*.payment_mode' => 'nullable|string',
            'rows.*.reference' => 'nullable|string',
            'rows.*.remarks' => 'nullable|string',
        ]);

        DB::transaction(function () use ($data, $request) {
            foreach ($data['rows'] as $row) {
                $att = EmployeeDailyAttendance::where('employee_id', $row['employee_id'])
                    ->whereDate('work_date', $data['work_date'])->first();
                $dayPayable = $att?->day_payable ?? 0;
                $totalAdvance = EmployeeAdvance::where('employee_id', $row['employee_id'])
                    ->whereDate('work_date', $data['work_date'])->sum('amount');
                $net = max(0, $dayPayable - $totalAdvance);

                EmployeeDailyPayment::updateOrCreate(
                    ['employee_id' => $row['employee_id'], 'work_date' => $data['work_date']],
                    [
                        'day_payable' => $dayPayable,
                        'total_advance' => $totalAdvance,
                        'net_payable' => $net,
                        'paid_amount' => $row['paid_amount'],
                        'payment_mode' => $row['payment_mode'] ?? 'Cash',
                        'reference' => $row['reference'] ?? null,
                        'paid_at' => now(),
                        'nominated_by' => $request->user()->id,
                        'remarks' => $row['remarks'] ?? null,
                    ]
                );
            }
        });

        return back()->with('success', 'Day pay nomination saved');
    }
}
