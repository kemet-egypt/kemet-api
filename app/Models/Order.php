<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: orders
// One row of orders. The fillable list is exactly the columns in the database.
class Order extends Model
{
    use HasUuids;
    protected $table = 'orders';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'tourist_id',
        'trip_id',
        'currency',
        'fx_rate',
        'subtotal_usd',
        'fee_usd',
        'total_usd',
        'status',
        'payment_provider',
        'payment_ref',
        'invoice_no',
        'created_at',
    ];

    protected $casts = [
        'fx_rate' => 'decimal:2',
        'subtotal_usd' => 'decimal:2',
        'fee_usd' => 'decimal:2',
        'total_usd' => 'decimal:2',
    ];
}
