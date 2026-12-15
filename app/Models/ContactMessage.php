<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: contact_messages
// One row of contact_messages. The fillable list is exactly the columns in the database.
class ContactMessage extends Model
{
    use HasUuids;
    protected $table = 'contact_messages';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'name',
        'email',
        'message',
        'created_at',
        'handled',
    ];

    protected $casts = [
        'handled' => 'boolean',
    ];
}
