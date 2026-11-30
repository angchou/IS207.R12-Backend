<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Size extends Model
{
    protected $table = 'sizes';

    protected $primaryKey = 'size_id';

    public $timestamps = false;

    protected $fillable = [
        'size_name',
    ];

    protected function casts(): array
    {
        return [
            'size_id' => 'integer',
        ];
    }

    public function productSizes(): HasMany
    {
        return $this->hasMany(ProductSize::class, 'size_id', 'size_id');
    }
}
