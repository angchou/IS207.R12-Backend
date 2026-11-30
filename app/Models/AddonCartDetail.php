<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AddonCartDetail extends Model
{
    protected $table = 'addon_cart_details';

    protected $primaryKey = 'addon_cart_detail_id';

    public $timestamps = false;

    protected $fillable = [
        'cart_id',
        'cart_detail_id',
        'addon_id',
    ];

    protected function casts(): array
    {
        return [
            'addon_cart_detail_id' => 'integer',
            'cart_id' => 'integer',
            'cart_detail_id' => 'integer',
            'addon_id' => 'integer',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class, 'cart_id', 'cart_id');
    }

    public function cartDetail(): BelongsTo
    {
        return $this->belongsTo(CartDetail::class, 'cart_detail_id', 'cart_detail_id');
    }

    public function addon(): BelongsTo
    {
        return $this->belongsTo(AddOn::class, 'addon_id', 'addon_id');
    }
}
