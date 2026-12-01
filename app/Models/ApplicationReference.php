<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationReference extends Model
{
    protected $fillable = [
        'application_id',
        'referee_name',
        'relationship',
        'contact',
        'notes',
        'confirmed',
        'confirmed_at',
    ];

    protected $casts = [
        'confirmed' => 'boolean',
        'confirmed_at' => 'datetime',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(HostApplication::class, 'application_id');
    }
}
