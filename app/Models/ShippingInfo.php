<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShippingInfo extends Model
{
    protected $table = 'shipping_infos';

    protected $primaryKey = 'info_id';

    public $timestamps = false;

    protected $fillable = [
        'account_id',
        'receiver_name',
        'phone_number',
        'city',
        'district',
        'address',
    ];

    protected function casts(): array
    {
        return [
            'info_id' => 'integer',
            'account_id' => 'integer',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id', 'account_id');
    }
}
