<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: admin_audit
// One row of admin_audit. The fillable list is exactly the columns in the database.
class AdminAudit extends Model
{
    protected $table = 'admin_audit';

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'at',
        'actor',
        'tbl',
        'row_id',
        'change',
    ];

    protected $casts = [
        'at' => 'datetime',
    ];
}
