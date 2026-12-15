<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: messages
// One row of messages. The fillable list is exactly the columns in the database.
class Message extends Model
{
    use HasUuids;
    protected $table = 'messages';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'booking_id',
        'sender_id',
        'body',
        'created_at',
        'read_at',
        'src_lang',
        'kind',
        'attach_path',
        'attach_name',
        'attach_type',
        'duration_s',
        'lat',
        'lon',
    ];

    protected $casts = [
        'read_at' => 'datetime',
        'duration_s' => 'integer',
    ];
}
