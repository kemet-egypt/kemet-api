<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: reports
// One row of reports. The fillable list is exactly the columns in the database.
class Report extends Model
{
    use HasUuids;
    protected $table = 'reports';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'reporter_id',
        'target_type',
        'target_id',
        'reason',
        'status',
        'created_at',
    ];

    protected $casts = [
    ];
}
