<?php

namespace App\Http\Resources\V1;

use App\Domain\Shared\Enums\Locale;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = Locale::tryFrom((string) $this->locale) ?? Locale::default();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'avatar_url' => $this->avatar_url,
            'has_password' => $this->password !== null,
            'locale' => $locale->value,
            'direction' => $locale->direction(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
