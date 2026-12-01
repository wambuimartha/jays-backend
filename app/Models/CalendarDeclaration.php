<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarDeclaration extends Model
{
    protected $fillable = [
        'property_id',
        'user_id',
        'checklist_answers',
        'confirmed_at',
    ];

    protected $casts = [
        'checklist_answers' => 'array',
        'confirmed_at' => 'datetime',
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
