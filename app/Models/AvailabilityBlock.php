<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: availability_blocks
// One row of availability_blocks. The fillable list is exactly the columns in the database.
class AvailabilityBlock extends Model
{
    use HasUuids;
    protected $table = 'availability_blocks';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'listing_id',
        'start_date',
        'end_date',
        'reason',
        'created_at',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
    ];
}
