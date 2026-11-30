<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AddonCategory extends Model
{
    protected $table = 'addon_categories';

    protected $primaryKey = 'category_id';

    public $timestamps = false;

    protected $fillable = [
        'category_name',
    ];

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
        ];
    }

    public function addOns(): HasMany
    {
        return $this->hasMany(AddOn::class, 'category_id', 'category_id');
    }
}
