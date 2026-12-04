<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Property extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'category',
        'property_type',
        'guest_access',
        'city_neighbourhood',
        'description',
        'bathrooms',
        'amenities',
        'safety_features',
        'status',
        'last_calendar_confirmed_at',
    ];

    protected $casts = [
        'amenities' => 'array',
        'safety_features' => 'array',
        'last_calendar_confirmed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(PropertyPhoto::class)->orderBy('order');
    }

    public function changeRequests(): HasMany
    {
        return $this->hasMany(PropertyChangeRequest::class);
    }

    public function availabilityDates(): HasMany
    {
        return $this->hasMany(AvailabilityDate::class);
    }

    public function calendarDeclarations(): HasMany
    {
        return $this->hasMany(CalendarDeclaration::class);
    }

    public static function ensureHomestaySuffix(?string $name, ?string $fallbackHostName = null): string
    {
        $trimmed = trim((string) $name);
        if ($trimmed === '') {
            $host = trim((string) $fallbackHostName);
            $base = $host !== '' ? "{$host}'s" : 'My';
            return "{$base} Homestay";
        }

        if (preg_match('/\bhomestay$/i', $trimmed)) {
            return $trimmed;
        }

        return "{$trimmed} Homestay";
    }

    public function isCalendarStale(int $staleDays = 14): bool
    {
        if (!$this->last_calendar_confirmed_at) {
            return true;
        }
        return $this->last_calendar_confirmed_at->addDays($staleDays)->isPast();
    }
}
