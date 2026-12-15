<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

// A login token. The real token is only ever in the browser; here we keep its hash.
class ApiToken extends Model
{
    use HasUuids;

    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = ['user_id', 'token_hash', 'name', 'last_used_at', 'expires_at', 'created_at'];

    protected $casts = ['last_used_at' => 'datetime', 'expires_at' => 'datetime', 'created_at' => 'datetime'];
}
