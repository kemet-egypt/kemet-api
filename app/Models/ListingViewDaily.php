<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: listing_views_daily
// One row of listing_views_daily. The fillable list is exactly the columns in the database.
class ListingViewDaily extends Model
{
    protected $table = 'listing_views_daily';

    protected $primaryKey = 'listing_id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'listing_id',
        'day',
        'n',
    ];

    protected $casts = [
        'day' => 'date',
        'n' => 'integer',
    ];
}
