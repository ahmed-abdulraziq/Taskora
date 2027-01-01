<?php

namespace App\Domain\Market\Models;

use App\Domain\Market\Enums\Specialty;
use App\Domain\Market\Enums\VerifyKind;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone who offers their work on the marketplace. It belongs to the
 * person, not to any company.
 *
 * @property int $id
 * @property int $user_id
 * @property string $slug
 * @property string $headline
 * @property Specialty $specialty
 * @property list<string> $skills
 * @property string $bio
 * @property string|null $city
 * @property list<array{title: string, text: string|null, url: string|null}> $works
 * @property bool $published
 * @property bool $available
 * @property CarbonImmutable|null $hidden_at
 * @property VerifyKind|null $verify_kind
 * @property string|null $verify_number
 * @property string|null $verify_status pending, approved or rejected
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
class FreelancerProfile extends Model
{
    protected $fillable = ['user_id', 'slug', 'headline', 'specialty', 'skills', 'bio', 'city', 'works', 'published', 'available'];

    protected $hidden = ['verify_number'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'specialty' => Specialty::class,
            'skills' => 'json:unicode',
            'works' => 'array',
            'published' => 'boolean',
            'available' => 'boolean',
            'hidden_at' => 'immutable_datetime',
            'verify_kind' => VerifyKind::class,
            'verify_number' => 'encrypted',
            'verified_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * What anyone can open: published, and its person in good standing.
     *
     * @param  Builder<FreelancerProfile>  $query
     */
    public function scopeListed(Builder $query): void
    {
        $query->where('published', true)->whereNull('hidden_at')
            ->whereHas('user', fn ($q) => $q->whereNull('suspended_at')->whereNull('deletes_at')->whereNull('anonymized_at'));
    }
}
