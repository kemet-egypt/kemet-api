<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: trip_items
// One row of trip_items. The fillable list is exactly the columns in the database.
class TripItem extends Model
{
    use HasUuids;
    protected $table = 'trip_items';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'trip_id',
        'listing_id',
        'day',
        'nights',
        'guests',
        'note',
        'created_at',
    ];

    protected $casts = [
        'day' => 'date',
        'nights' => 'integer',
        'guests' => 'integer',
    ];
}
