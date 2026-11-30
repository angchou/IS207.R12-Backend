<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductSize extends Model
{
    protected $table = 'product_sizes';

    protected $primaryKey = 'product_size_id';

    public $timestamps = false;

    protected $fillable = [
        'size_id',
        'product_id',
        'price',
    ];

    protected function casts(): array
    {
        return [
            'product_size_id' => 'integer',
            'size_id' => 'integer',
            'product_id' => 'integer',
            'price' => 'float',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class, 'size_id', 'size_id');
    }
}
