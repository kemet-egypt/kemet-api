<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: trips
// One row of trips. The fillable list is exactly the columns in the database.
class Trip extends Model
{
    use HasUuids;
    protected $table = 'trips';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'user_id',
        'title',
        'status',
        'created_at',
    ];

    protected $casts = [
    ];
}
