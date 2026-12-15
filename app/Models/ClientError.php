<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: client_errors
// One row of client_errors. The fillable list is exactly the columns in the database.
class ClientError extends Model
{
    protected $table = 'client_errors';

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'at',
        'page',
        'msg',
        'ua',
    ];

    protected $casts = [
        'at' => 'datetime',
    ];
}
