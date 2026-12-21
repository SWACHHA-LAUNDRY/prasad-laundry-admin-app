<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $fillable = [
        'order_id', 'invoice_number', 'taxable_amount', 'gst_rate', 'gst_inclusive', 'discount_amount', 'cgst_amount', 'sgst_amount',
        'igst_amount', 'total_amount', 'pdf_url',
    ];

    protected $casts = [
        'taxable_amount' => 'decimal:2',
        'gst_rate' => 'decimal:2',
        'gst_inclusive' => 'boolean',
        'discount_amount' => 'decimal:2',
        'cgst_amount' => 'decimal:2',
        'sgst_amount' => 'decimal:2',
        'igst_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }
}
