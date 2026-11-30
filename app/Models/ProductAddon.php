<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductAddon extends Model
{
    protected $table = 'product_addons';

    protected $primaryKey = 'product_addon_id';

    public $timestamps = false;

    protected $fillable = [
        'product_id',
        'addon_id',
    ];

    protected function casts(): array
    {
        return [
            'product_addon_id' => 'integer',
            'product_id' => 'integer',
            'addon_id' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function addon(): BelongsTo
    {
        return $this->belongsTo(AddOn::class, 'addon_id', 'addon_id');
    }
}
