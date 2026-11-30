<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class Account extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $table = 'accounts';

    protected $primaryKey = 'account_id';

    public $timestamps = false;

    protected $fillable = [
        'role_id',
        'username',
        'email',
        'password',
        'point',
        'created_at',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'account_id' => 'integer',
            'role_id' => 'integer',
            'point' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id', 'role_id');
    }

    public function shippingInfos(): HasMany
    {
        return $this->hasMany(ShippingInfo::class, 'account_id', 'account_id');
    }

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class, 'account_id', 'account_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'account_id', 'account_id');
    }
}
