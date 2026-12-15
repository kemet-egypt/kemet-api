<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: search_synonyms
// One row of search_synonyms. The fillable list is exactly the columns in the database.
class SearchSynonym extends Model
{
    protected $table = 'search_synonyms';

    protected $primaryKey = 'term';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'term',
        'en',
    ];

    protected $casts = [
    ];
}
