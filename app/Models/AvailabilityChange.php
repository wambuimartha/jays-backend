<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AvailabilityChange extends Model
{
    protected $fillable = [
        'property_id',
        'user_id',
        'action',
        'date_start',
        'date_end',
        'details',
    ];

    protected $casts = [
        'date_start' => 'date',
        'date_end' => 'date',
        'details' => 'array',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
