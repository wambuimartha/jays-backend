<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class HostApplication extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'answers',
        'submitted_at',
        'retention_until',
    ];

    protected $casts = [
        'answers' => 'array',
        'submitted_at' => 'datetime',
        'retention_until' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function references(): HasMany
    {
        return $this->hasMany(ApplicationReference::class, 'application_id');
    }

    public function evaluation(): HasOne
    {
        return $this->hasOne(ApplicationEvaluation::class, 'application_id');
    }

    public function verificationSteps(): HasMany
    {
        return $this->hasMany(VerificationStep::class, 'application_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(PropertyPhoto::class, 'application_id');
    }
}
