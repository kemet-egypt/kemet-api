<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

// Table: partners
// One row of partners. The fillable list is exactly the columns in the database.
class Partner extends Model
{
    use HasUuids;
    protected $table = 'partners';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'user_id',
        'category',
        'business_name',
        'city',
        'details',
        'documents',
        'status',
        'created_at',
        'country',
        'phone',
        'description',
        'services',
        'submitted_at',
        'reviewed_at',
        'review_note',
        'photo_path',
        'phone2',
        'id_name',
        'national_id',
        'address',
        'wizard_step',
        'verified_at',
        'price_locked',
    ];

    protected $casts = [
        'details' => 'array',
        'documents' => 'array',
        'services' => 'array',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'address' => 'array',
        'wizard_step' => 'integer',
        'verified_at' => 'datetime',
        'price_locked' => 'boolean',
    ];
}
