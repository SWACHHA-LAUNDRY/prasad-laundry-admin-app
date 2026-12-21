<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    protected $fillable = [
        'name', 'phone', 'department', 'basic_labour_rate', 'overtime_rate', 'join_date', 'is_active',
    ];

    protected $casts = [
        'basic_labour_rate' => 'decimal:2',
        'overtime_rate' => 'decimal:2',
        'join_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function attendance()
    {
        return $this->hasMany(EmployeeDailyAttendance::class);
    }

    public function advances()
    {
        return $this->hasMany(EmployeeAdvance::class);
    }

    public function payments()
    {
        return $this->hasMany(EmployeeDailyPayment::class);
    }

    public function wagePayments()
    {
        return $this->hasMany(EmployeeWagePayment::class);
    }
}
