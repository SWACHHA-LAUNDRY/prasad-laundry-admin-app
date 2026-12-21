<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeDailyAttendance extends Model
{
    protected $table = 'employee_daily_attendance';

    protected $fillable = [
        'employee_id', 'work_date', 'status', 'day_factor', 'day_payable',
        'overtime_hours', 'overtime_amount', 'extra_wage', 'extra_note',
    ];

    protected $casts = [
        'work_date' => 'date',
        'day_factor' => 'decimal:2',
        'day_payable' => 'decimal:2',
        'overtime_hours' => 'decimal:2',
        'overtime_amount' => 'decimal:2',
        'extra_wage' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
