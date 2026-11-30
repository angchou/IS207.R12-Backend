<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AddonOrderDetail extends Model
{
    protected $table = 'addon_order_details';

    protected $primaryKey = 'addon_order_detail_id';

    public $timestamps = false;

    protected $fillable = [
        'order_detail_id',
        'addon_id',
        'price',
    ];

    protected function casts(): array
    {
        return [
            'addon_order_detail_id' => 'integer',
            'order_detail_id' => 'integer',
            'addon_id' => 'integer',
            'price' => 'float',
        ];
    }

    public function orderDetail(): BelongsTo
    {
        return $this->belongsTo(OrderDetail::class, 'order_detail_id', 'order_detail_id');
    }

    public function addon(): BelongsTo
    {
        return $this->belongsTo(AddOn::class, 'addon_id', 'addon_id');
    }
}
