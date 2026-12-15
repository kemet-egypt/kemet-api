<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: support_messages
// One row of support_messages. The fillable list is exactly the columns in the database.
class SupportMessage extends Model
{
    use HasUuids;
    protected $table = 'support_messages';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'ticket_id',
        'sender_id',
        'from_support',
        'internal',
        'system',
        'body',
        'attach_path',
        'attach_name',
        'attach_type',
        'created_at',
        'read_at',
        'src_lang',
    ];

    protected $casts = [
        'from_support' => 'boolean',
        'internal' => 'boolean',
        'system' => 'boolean',
        'read_at' => 'datetime',
    ];
}
