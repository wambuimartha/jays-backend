<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agreement extends Model
{
    protected $fillable = [
        'type', // host_partner, statutory_legal
        'title',
        'version',
        'content',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function acceptances(): HasMany
    {
        return $this->hasMany(AgreementAcceptance::class);
    }
}
