<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AccessRequest extends Model
{
    protected $fillable = [
        'name',
        'email',
        'phone',
        'city_neighbourhood',
        'referee_name',
        'referee_relationship',
        'referee_contact',
        'referee_church',
        'line_about_you',
        'consent_given',
        'status',
        'notes_from_referee_call',
        'declined_reason',
    ];

    protected $casts = [
        'consent_given' => 'boolean',
    ];

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }
}
