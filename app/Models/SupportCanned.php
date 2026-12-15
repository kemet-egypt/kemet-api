<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: support_canned
// One row of support_canned. The fillable list is exactly the columns in the database.
class SupportCanned extends Model
{
    use HasUuids;
    protected $table = 'support_canned';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'title',
        'body',
        'created_at',
    ];

    protected $casts = [
    ];
}
