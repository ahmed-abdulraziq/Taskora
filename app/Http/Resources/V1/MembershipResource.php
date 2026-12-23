<?php

namespace App\Http\Resources\V1;

use App\Domain\Companies\Models\Membership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Membership
 */
class MembershipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'avatar_url' => $this->user->avatar_url,
            ],
            'role' => $this->role->value,
            // A company role (T-509) adding permissions to a Member.
            'custom_role_id' => $this->custom_role_id,
            'status' => $this->status->value,
            'job_title' => $this->job_title,
            'department' => $this->whenLoaded('department', fn () => $this->department?->only(['id', 'name'])),
            'manager_id' => $this->manager_id,
            'joined_at' => $this->joined_at?->toIso8601String(),
        ];
    }
}
