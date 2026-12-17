<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeDailyAttendance extends Model
{
    protected $table = 'employee_daily_attendance';

    protected $fillable = [
        'employee_id', 'work_date', 'status', 'day_factor', 'day_payable',
    ];

    protected $casts = [
        'work_date' => 'date',
        'day_factor' => 'decimal:2',
        'day_payable' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
