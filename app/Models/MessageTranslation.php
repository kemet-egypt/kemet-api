<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: message_translations
// One row of message_translations. The fillable list is exactly the columns in the database.
class MessageTranslation extends Model
{
    protected $table = 'message_translations';

    protected $primaryKey = 'message_id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'message_id',
        'lang',
        'body',
        'created_at',
    ];

    protected $casts = [
    ];
}
