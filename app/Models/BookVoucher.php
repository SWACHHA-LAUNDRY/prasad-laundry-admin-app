<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookVoucher extends Model
{
    protected $fillable = [
        'voucher_no', 'voucher_date', 'kind', 'category', 'expense_head', 'amount',
        'payment_mode', 'account', 'from_account', 'to_account', 'employee_id', 'client_id', 'note', 'created_by',
    ];

    protected $casts = [
        'voucher_date' => 'date',
        'amount' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
