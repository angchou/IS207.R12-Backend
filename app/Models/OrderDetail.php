<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderDetail extends Model
{
    protected $table = 'order_details';

    protected $primaryKey = 'order_detail_id';

    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'product_size_id',
        'combo_id',
        'quantity',
        'unit_price',
        'total',
    ];

    protected function casts(): array
    {
        return [
            'order_detail_id' => 'integer',
            'order_id' => 'integer',
            'product_size_id' => 'integer',
            'combo_id' => 'integer',
            'quantity' => 'integer',
            'unit_price' => 'float',
            'total' => 'float',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }

    public function productSize(): BelongsTo
    {
        return $this->belongsTo(ProductSize::class, 'product_size_id', 'product_size_id');
    }

    public function combo(): BelongsTo
    {
        return $this->belongsTo(Combo::class, 'combo_id', 'combo_id');
    }

    public function addonOrderDetails(): HasMany
    {
        return $this->hasMany(AddonOrderDetail::class, 'order_detail_id', 'order_detail_id');
    }
}
