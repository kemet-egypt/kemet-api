<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: booking_codes
// One row of booking_codes. The fillable list is exactly the columns in the database.
class BookingCode extends Model
{
    use HasUuids;
    protected $table = 'booking_codes';

    protected $primaryKey = 'booking_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'booking_id',
        'code',
        'attempts',
    ];

    protected $casts = [
        'attempts' => 'integer',
    ];
}
