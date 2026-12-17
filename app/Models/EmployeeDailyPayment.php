<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeDailyPayment extends Model
{
    protected $fillable = [
        'employee_id', 'work_date', 'day_payable', 'total_advance', 'net_payable',
        'paid_amount', 'payment_mode', 'reference', 'paid_at', 'nominated_by', 'remarks',
    ];

    protected $casts = [
        'work_date' => 'date',
        'day_payable' => 'decimal:2',
        'total_advance' => 'decimal:2',
        'net_payable' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
