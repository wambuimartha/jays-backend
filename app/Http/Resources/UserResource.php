<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'whatsapp_opt_in' => (bool) $this->whatsapp_opt_in,
            'role' => $this->role,
            'status' => $this->status,
            'access_level' => $this->access_level,
            'has_password' => $this->has_password,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'application_status' => $this->application?->status,
            'property_status' => $this->property?->status,
        ];
    }
}
