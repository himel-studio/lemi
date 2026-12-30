<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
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
            'role' => $this->role instanceof UserRole ? $this->role->value : (string) $this->role,
            'is_active' => (bool) $this->is_active,
            'deactivated_at' => $this->deactivated_at?->toJSON(),
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'requires_two_factor_setup' => $this->requiresTwoFactorSetup(),
            'created_at' => $this->created_at?->toJSON(),
            'updated_at' => $this->updated_at?->toJSON(),
        ];
    }
}
