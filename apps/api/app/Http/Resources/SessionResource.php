<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this['id'],
            'ip_address' => $this['ip_address'],
            'user_agent' => $this['user_agent'],
            'device' => (string) $this['device'],
            'last_activity' => $this['last_activity'],
            'is_current' => (bool) $this['is_current'],
        ];
    }
}
