<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderStatus extends Model
{
    protected $table = 'order_statuses';

    protected $primaryKey = 'order_status_id';

    public $timestamps = false;

    protected $fillable = [
        'status_id',
        'order_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'order_status_id' => 'integer',
            'status_id' => 'integer',
            'order_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(Status::class, 'status_id', 'status_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }
}
