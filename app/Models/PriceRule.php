<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: price_rules
// One row of price_rules. The fillable list is exactly the columns in the database.
class PriceRule extends Model
{
    use HasUuids;
    protected $table = 'price_rules';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'listing_id',
        'kind',
        'pct',
        'date_from',
        'date_to',
        'days_ahead',
        'active',
        'created_at',
    ];

    protected $casts = [
        'pct' => 'decimal:2',
        'date_from' => 'date',
        'date_to' => 'date',
        'days_ahead' => 'integer',
        'active' => 'boolean',
    ];
}
