<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: trip_shares
// One row of trip_shares. The fillable list is exactly the columns in the database.
class TripShare extends Model
{
    use HasUuids;
    protected $table = 'trip_shares';

    protected $primaryKey = 'token';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'token',
        'booking_id',
        'expires_at',
        'created_at',
        'share_location',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'share_location' => 'boolean',
    ];
}
