<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: favorites
// One row of favorites. The fillable list is exactly the columns in the database.
class Favorite extends Model
{
    protected $table = 'favorites';

    protected $primaryKey = 'user_id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'listing_id',
        'created_at',
        'reminded_at',
    ];

    protected $casts = [
        'reminded_at' => 'datetime',
    ];
}
