<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserInvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role instanceof UserRole ? $this->role->value : (string) $this->role,
            'status' => $this->status(),
            'invited_by' => $this->inviter !== null ? [
                'id' => $this->inviter->id,
                'name' => $this->inviter->name,
                'email' => $this->inviter->email,
            ] : null,
            'expires_at' => $this->expires_at?->toJSON(),
            'accepted_at' => $this->accepted_at?->toJSON(),
            'revoked_at' => $this->revoked_at?->toJSON(),
            'created_at' => $this->created_at?->toJSON(),
        ];
    }
}
