<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: reviews
// One row of reviews. The fillable list is exactly the columns in the database.
class Review extends Model
{
    use HasUuids;
    protected $table = 'reviews';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'listing_id',
        'booking_id',
        'tourist_id',
        'rating',
        'body',
        'created_at',
        'hidden',
        'hidden_reason',
        'partner_reply',
        'replied_at',
    ];

    protected $casts = [
        'rating' => 'integer',
        'hidden' => 'boolean',
        'replied_at' => 'datetime',
    ];
}
