<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: withdrawals
// One row of withdrawals. The fillable list is exactly the columns in the database.
class Withdrawal extends Model
{
    use HasUuids;
    protected $table = 'withdrawals';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'partner_id',
        'user_id',
        'amount_usd',
        'method',
        'account_name',
        'account_number',
        'bank_name',
        'status',
        'note',
        'created_at',
        'processed_at',
    ];

    protected $casts = [
        'amount_usd' => 'decimal:2',
        'processed_at' => 'datetime',
    ];
}
