<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: refund_requests
// One row of refund_requests. The fillable list is exactly the columns in the database.
class RefundRequest extends Model
{
    use HasUuids;
    protected $table = 'refund_requests';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'order_id',
        'tourist_id',
        'refund_pct',
        'refund_usd',
        'status',
        'note',
        'created_at',
        'processed_at',
    ];

    protected $casts = [
        'refund_pct' => 'integer',
        'refund_usd' => 'decimal:2',
        'processed_at' => 'datetime',
    ];
}
