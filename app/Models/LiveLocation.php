<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: live_locations
// One row of live_locations. The fillable list is exactly the columns in the database.
class LiveLocation extends Model
{
    use HasUuids;
    protected $table = 'live_locations';

    protected $primaryKey = 'booking_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = true;

    protected $fillable = [
        'booking_id',
        'lat',
        'lng',
        'accuracy_m',
        'speed_mps',
        'heading',
        'updated_at',
    ];

    protected $casts = [
    ];
}
