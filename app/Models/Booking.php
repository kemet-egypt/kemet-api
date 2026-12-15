<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: bookings
// One row of bookings. The fillable list is exactly the columns in the database.
class Booking extends Model
{
    use HasUuids;
    protected $table = 'bookings';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'tourist_id',
        'listing_id',
        'starts_at',
        'ends_at',
        'total_usd',
        'platform_fee_usd',
        'status',
        'payment_ref',
        'created_at',
        'order_id',
        'guests',
        'pickup_place',
        'dropoff_place',
        'pickup_time',
        'contact_phone',
        'driver_name',
        'vehicle_label',
        'respond_by',
        'decline_reason',
        'responded_at',
        'pay_by',
        'pay_reminded',
        'expire_reason',
        'trip_stage',
        'trip_stage_at',
        'code_verified',
        'rem24',
        'partner_nudged',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'total_usd' => 'decimal:2',
        'platform_fee_usd' => 'decimal:2',
        'guests' => 'integer',
        'respond_by' => 'datetime',
        'responded_at' => 'datetime',
        'pay_by' => 'datetime',
        'pay_reminded' => 'boolean',
        'trip_stage_at' => 'datetime',
        'code_verified' => 'boolean',
        'rem24' => 'boolean',
        'partner_nudged' => 'boolean',
    ];
}
