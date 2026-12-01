<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyPhoto extends Model
{
    protected $fillable = [
        'property_id',
        'application_id',
        'path',
        'order',
        'caption',
    ];

    protected $casts = [
        'order' => 'integer',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(HostApplication::class);
    }
}
