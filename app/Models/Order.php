<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const STATUSES = [
        'ORDER_PLACED',
        'RIDER_ASSIGNED',
        'OUT_FOR_PICKUP',
        'PICKED_UP',
        'RECEIVED_AT_FACILITY',
        'IN_PROCESSING',
        'PACKED_AND_INVOICED',
        'OUT_FOR_DELIVERY',
        'DELIVERED',
    ];

    protected $fillable = [
        'order_number', 'client_id', 'rider_id', 'address_id', 'status', 'booking_mode',
        'pickup_slot', 'approx_quantity', 'confirmed_piece_count', 'piece_confirmed_by',
        'piece_confirmed_role', 'piece_confirmed_at', 'care_instructions', 'identification_tag',
        'collection_mode', 'collection_notes', 'collection_items',
        'laundry_collected_at', 'laundry_collected_pieces', 'laundry_handed_at', 'laundry_handed_pieces',
        'subtotal', 'tax_amount', 'gst_rate', 'gst_inclusive',
        'total_amount', 'payment_status', 'payment_mode', 'coupon_code', 'discount_amount',
        'weight_photo_url', 'zone',
    ];

    protected $casts = [
        'pickup_slot' => 'datetime',
        'piece_confirmed_at' => 'datetime',
        'laundry_collected_at' => 'datetime',
        'laundry_handed_at' => 'datetime',
        'confirmed_piece_count' => 'integer',
        'laundry_collected_pieces' => 'integer',
        'laundry_handed_pieces' => 'integer',
        'collection_items' => 'array',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'gst_rate' => 'decimal:2',
        'gst_inclusive' => 'boolean',
        'total_amount' => 'decimal:2',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function rider()
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    public function address()
    {
        return $this->belongsTo(ClientAddress::class, 'address_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function tags()
    {
        return $this->hasMany(OrderTag::class)->orderBy('piece_no');
    }

    public function pieceConfirmer()
    {
        return $this->belongsTo(User::class, 'piece_confirmed_by');
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
