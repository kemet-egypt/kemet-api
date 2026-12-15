<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: payment_attempts
// One row of payment_attempts. The fillable list is exactly the columns in the database.
class PaymentAttempt extends Model
{
    use HasUuids;
    protected $table = 'payment_attempts';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'order_id',
        'tourist_id',
        'provider',
        'amount_cents',
        'currency',
        'status',
        'provider_txn_id',
        'created_at',
    ];

    protected $casts = [
        'amount_cents' => 'integer',
    ];
}
