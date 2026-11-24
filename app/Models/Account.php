<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;
use App\Models\Role;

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
    ];

    protected $hidden = [
        'password',
    ];

    // Bổ sung phương thức mối quan hệ với bảng roles
    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id', 'role_id');
    }
}