<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: chat_sessions
// One row of chat_sessions. The fillable list is exactly the columns in the database.
class ChatSession extends Model
{
    use HasUuids;
    protected $table = 'chat_sessions';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = true;

    protected $fillable = [
        'id',
        'user_id',
        'title',
        'messages',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'messages' => 'array',
    ];
}
