<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeWagePayment extends Model
{
    protected $fillable = [
        'employee_id', 'paid_on', 'amount', 'payment_mode', 'note', 'created_by',
    ];

    protected $casts = [
        'paid_on' => 'date',
        'amount' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
