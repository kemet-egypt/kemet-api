<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: saved_searches
// One row of saved_searches. The fillable list is exactly the columns in the database.
class SavedSearch extends Model
{
    use HasUuids;
    protected $table = 'saved_searches';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'user_id',
        'name',
        'kind',
        'city',
        'min_usd',
        'max_usd',
        'q',
        'alerts',
        'created_at',
    ];

    protected $casts = [
        'min_usd' => 'decimal:2',
        'max_usd' => 'decimal:2',
        'alerts' => 'boolean',
    ];
}
