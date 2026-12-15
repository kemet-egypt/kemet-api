<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: notifications
// One row of notifications. The fillable list is exactly the columns in the database.
class Notification extends Model
{
    use HasUuids;
    protected $table = 'notifications';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'user_id',
        'title',
        'body',
        'link',
        'read',
        'created_at',
        'emailed_at',
    ];

    protected $casts = [
        'read' => 'boolean',
        'emailed_at' => 'datetime',
    ];
}
