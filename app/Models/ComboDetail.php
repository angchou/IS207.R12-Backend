<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComboDetail extends Model
{
    protected $table = 'combo_details';

    protected $primaryKey = 'combo_detail_id';

    public $timestamps = false;

    protected $fillable = [
        'combo_id',
        'product_size_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'combo_detail_id' => 'integer',
            'combo_id' => 'integer',
            'product_size_id' => 'integer',
        ];
    }

    public function combo(): BelongsTo
    {
        return $this->belongsTo(Combo::class, 'combo_id', 'combo_id');
    }

    public function productSize(): BelongsTo
    {
        return $this->belongsTo(ProductSize::class, 'product_size_id', 'product_size_id');
    }
}
