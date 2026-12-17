<?php

namespace App\Http\Resources\V1;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Company
 */
class CompanyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Membership|null $membership */
        $membership = $this->resource->getRelationValue('membership')
            ?? $this->resource->membershipFor($request->user());

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'logo_url' => $this->logo_url,
            'domain' => $this->domain,
            'timezone' => $this->timezone,
            'locale' => $this->locale,
            'work_week' => $this->work_week,
            'week_starts_on' => $this->week_starts_on,
            'role' => $membership?->role->value,
            'permissions' => $membership ? array_map(fn ($p) => $p->value, $membership->role->permissions()) : [],
        ];
    }
}
