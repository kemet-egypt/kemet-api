<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: destination_bookings
// One row of destination_bookings. The fillable list is exactly the columns in the database.
class DestinationBooking extends Model
{
    use HasUuids;
    protected $table = 'destination_bookings';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'tourist_id',
        'destination',
        'visit_date',
        'slot',
        'guests',
        'status',
        'created_at',
    ];

    protected $casts = [
        'visit_date' => 'date',
        'guests' => 'integer',
    ];
}
