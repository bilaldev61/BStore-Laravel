<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VendorStaffResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'is_owner' => $this->isOwner(),
            'permissions' => $this->role->permissions(),
            'user' => $this->whenLoaded('user', fn () => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
            ]),
            'invited_by' => $this->whenLoaded('inviter', fn () => $this->inviter === null ? null : [
                'id' => $this->inviter->id,
                'name' => $this->inviter->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
