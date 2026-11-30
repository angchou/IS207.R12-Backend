<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CartDetail extends Model
{
    protected $table = 'cart_details';

    protected $primaryKey = 'cart_detail_id';

    public $timestamps = false;

    protected $fillable = [
        'cart_id',
        'product_size_id',
        'combo_id',
        'quantity',
    ];

    protected function casts(): array
    {
        return [
            'cart_detail_id' => 'integer',
            'cart_id' => 'integer',
            'product_size_id' => 'integer',
            'combo_id' => 'integer',
            'quantity' => 'integer',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class, 'cart_id', 'cart_id');
    }

    public function productSize(): BelongsTo
    {
        return $this->belongsTo(ProductSize::class, 'product_size_id', 'product_size_id');
    }

    public function combo(): BelongsTo
    {
        return $this->belongsTo(Combo::class, 'combo_id', 'combo_id');
    }

    public function addonCartDetails(): HasMany
    {
        return $this->hasMany(AddonCartDetail::class, 'cart_detail_id', 'cart_detail_id');
    }
}
