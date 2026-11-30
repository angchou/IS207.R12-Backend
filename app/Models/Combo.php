<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Combo extends Model
{
    protected $table = 'combos';

    protected $primaryKey = 'combo_id';

    public $timestamps = false;

    protected $fillable = [
        'combo_name',
        'price',
        'original_price',
        'image',
        'description',
        'badge',
        'tag',
        'status',
        'review_count',
        'total_rating',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'combo_id' => 'integer',
            'price' => 'float',
            'original_price' => 'float',
            'review_count' => 'integer',
            'total_rating' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function comboDetails(): HasMany
    {
        return $this->hasMany(ComboDetail::class, 'combo_id', 'combo_id');
    }
}
