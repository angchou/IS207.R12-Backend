<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cart extends Model
{
    protected $table = 'carts';

    protected $primaryKey = 'cart_id';

    public $timestamps = false;

    protected $fillable = [
        'account_id',
    ];

    protected function casts(): array
    {
        return [
            'cart_id' => 'integer',
            'account_id' => 'integer',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id', 'account_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(CartDetail::class, 'cart_id', 'cart_id');
    }
}
