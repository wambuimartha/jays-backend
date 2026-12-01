<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'phone',
        'whatsapp_opt_in',
        'role',
        'status',
        'access_level',
        'password',
        'password_set_at',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_set_at' => 'datetime',
            'last_login_at' => 'datetime',
            'whatsapp_opt_in' => 'boolean',
        ];
    }

    public function getHasPasswordAttribute(): bool
    {
        return !is_null($this->password);
    }

    public function isStaff(): bool
    {
        return $this->role === 'staff';
    }

    public function isHost(): bool
    {
        return $this->role === 'host';
    }

    public function isApproved(): bool
    {
        return in_array($this->access_level, ['approved', 'active'], true);
    }

    public function isActive(): bool
    {
        return $this->access_level === 'active' && $this->status === 'active';
    }

    public function application(): HasOne
    {
        return $this->hasOne(HostApplication::class);
    }

    public function property(): HasOne
    {
        return $this->hasOne(Property::class);
    }

    public function agreementAcceptances(): HasMany
    {
        return $this->hasMany(AgreementAcceptance::class);
    }

    public function complianceDocuments(): HasMany
    {
        return $this->hasMany(ComplianceDocument::class);
    }

    public function calendarDeclarations(): HasMany
    {
        return $this->hasMany(CalendarDeclaration::class);
    }
}
