<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AddOn extends Model
{
    protected $table = 'add_ons';

    protected $primaryKey = 'addon_id';

    public $timestamps = false;

    protected $fillable = [
        'category_id',
        'addon_name',
        'price',
        'image',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'addon_id' => 'integer',
            'category_id' => 'integer',
            'price' => 'float',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AddonCategory::class, 'category_id', 'category_id');
    }
}
