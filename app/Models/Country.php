<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    protected $fillable = ['code', 'name', 'phone_code', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];
}
