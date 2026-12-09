<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $table = 'orders';

    protected $primaryKey = 'order_id';

    public $timestamps = false;

    protected $fillable = [
        'payment_id',
        'account_id',
        'delivery_id',
        'total',
        'earned_point',
        'used_point',
        'customer_note',
        'receiver_name',
        'phone_number',
        'full_address',
        'cancel_reason',
        'rating',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'payment_id' => 'integer',
            'account_id' => 'integer',
            'delivery_id' => 'integer',
            'total' => 'float',
            'earned_point' => 'integer',
            'used_point' => 'integer',
            'rating' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_id', 'payment_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id', 'account_id');
    }

    public function shipper(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'delivery_id', 'account_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(OrderDetail::class, 'order_id', 'order_id');
    }

    public function orderStatuses(): HasMany
    {
        return $this->hasMany(OrderStatus::class, 'order_id', 'order_id');
    }
}
