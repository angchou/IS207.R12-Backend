<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    protected $table = 'payment_methods';

    protected $primaryKey = 'payment_id';

    public $timestamps = false;

    protected $fillable = [
        'payment_name',
    ];

    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
        ];
    }
}
