<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: reschedule_requests
// One row of reschedule_requests. The fillable list is exactly the columns in the database.
class RescheduleRequest extends Model
{
    use HasUuids;
    protected $table = 'reschedule_requests';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'booking_id',
        'new_starts_at',
        'new_ends_at',
        'status',
        'reason',
        'created_at',
        'decided_at',
    ];

    protected $casts = [
        'new_starts_at' => 'datetime',
        'new_ends_at' => 'datetime',
        'decided_at' => 'datetime',
    ];
}
