<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Banner extends Model
{
    protected $table = 'banners';

    protected $primaryKey = 'banner_id';

    protected $fillable = [
        'banner_title',
        'is_active',
        'source_type',
        'product_id',
        'product_size_id',
        'combo_id',
        'hero_badge',
        'headline_main',
        'headline_highlight',
        'headline_sub',
        'description',
        'primary_cta_text',
        'primary_cta_link',
        'secondary_cta_text',
        'secondary_cta_link',
        'delivery_subtext',
        'quality_subtext',
        'featured_badge',
        'featured_name',
        'image',
        'price',
        'original_price',
        'tag',
        'status',
        'review_count',
        'total_rating',
        'top_promo_enabled',
        'top_promo_text',
    ];

    protected function casts(): array
    {
        return [
            'banner_id' => 'integer',
            'is_active' => 'boolean',
            'product_id' => 'integer',
            'product_size_id' => 'integer',
            'combo_id' => 'integer',
            'price' => 'float',
            'original_price' => 'float',
            'review_count' => 'integer',
            'total_rating' => 'integer',
            'top_promo_enabled' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function productSize(): BelongsTo
    {
        return $this->belongsTo(ProductSize::class, 'product_size_id', 'product_size_id');
    }

    public function combo(): BelongsTo
    {
        return $this->belongsTo(Combo::class, 'combo_id', 'combo_id');
    }
}
