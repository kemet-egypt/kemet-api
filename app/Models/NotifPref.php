<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: notif_prefs
// One row of notif_prefs. The fillable list is exactly the columns in the database.
class NotifPref extends Model
{
    use HasUuids;
    protected $table = 'notif_prefs';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = true;

    protected $fillable = [
        'user_id',
        'email_enabled',
        'push_enabled',
        'quiet_from',
        'quiet_to',
        'updated_at',
    ];

    protected $casts = [
        'email_enabled' => 'boolean',
        'push_enabled' => 'boolean',
        'quiet_from' => 'integer',
        'quiet_to' => 'integer',
    ];
}
