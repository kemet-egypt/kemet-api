<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// One login account. The id is a UUID so the same value is used in every table.
class User extends Authenticatable
{
    use HasUuids, Notifiable;

    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = ['email', 'password', 'email_verified_at'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // The tourist/partner/admin row that belongs to this login.
    public function profile()
    {
        return $this->hasOne(Profile::class, 'id', 'id');
    }

    public function partner()
    {
        return $this->hasOne(Partner::class, 'user_id', 'id');
    }

    public function isAdmin(): bool
    {
        return optional($this->profile)->role === 'admin';
    }
}
