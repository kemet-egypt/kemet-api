<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: profiles
// One row of profiles. The fillable list is exactly the columns in the database.
class Profile extends Model
{
    use HasUuids;
    protected $table = 'profiles';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'full_name',
        'phone',
        'nationality',
        'passport',
        'avatar_path',
        'role',
        'created_at',
        'email',
        'country',
        'first_name',
        'last_name',
        'chat_lang',
        'last_seen_at',
        'show_presence',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'show_presence' => 'boolean',
    ];
}
