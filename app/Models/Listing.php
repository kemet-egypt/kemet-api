<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: listings
// One row of listings. The fillable list is exactly the columns in the database.
class Listing extends Model
{
    use HasUuids;
    protected $table = 'listings';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'partner_id',
        'kind',
        'title',
        'description',
        'city',
        'price_usd',
        'price_unit',
        'attributes',
        'photos',
        'active',
        'created_at',
        'lat',
        'lng',
        'rating_avg',
        'rating_count',
        'price_locked',
        'views',
        'sort_order',
        'buffer_hours',
    ];

    protected $casts = [
        'price_usd' => 'decimal:2',
        'attributes' => 'array',
        'photos' => 'array',
        'active' => 'boolean',
        'rating_avg' => 'decimal:2',
        'rating_count' => 'integer',
        'price_locked' => 'boolean',
        'views' => 'integer',
        'sort_order' => 'integer',
        'buffer_hours' => 'integer',
    ];
}
