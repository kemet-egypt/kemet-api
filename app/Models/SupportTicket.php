<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: support_tickets
// One row of support_tickets. The fillable list is exactly the columns in the database.
class SupportTicket extends Model
{
    use HasUuids;
    protected $table = 'support_tickets';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'user_id',
        'booking_id',
        'subject',
        'category',
        'status',
        'created_at',
        'last_message_at',
        'closed_at',
        'csat',
        'csat_note',
        'dispute_pct_suggested',
        'dispute_decision_pct',
        'dispute_note',
        'decided_at',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
        'closed_at' => 'datetime',
        'csat' => 'integer',
        'dispute_pct_suggested' => 'integer',
        'dispute_decision_pct' => 'integer',
        'decided_at' => 'datetime',
    ];
}
