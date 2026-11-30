<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $table = 'products';

    protected $primaryKey = 'product_id';

    public $timestamps = false;

    protected $fillable = [
        'category_id',
        'product_name',
        'image',
        'description',
        'status',
        'tag',
        'review_count',
        'total_rating',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'category_id' => 'integer',
            'review_count' => 'integer',
            'total_rating' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id', 'category_id');
    }

    public function productSizes(): HasMany
    {
        return $this->hasMany(ProductSize::class, 'product_id', 'product_id');
    }

    public function productAddons(): HasMany
    {
        return $this->hasMany(ProductAddon::class, 'product_id', 'product_id');
    }

    public function addons(): BelongsToMany
    {
        return $this->belongsToMany(
            AddOn::class,
            'product_addons',
            'product_id',
            'addon_id',
            'product_id',
            'addon_id'
        );
    }
}
