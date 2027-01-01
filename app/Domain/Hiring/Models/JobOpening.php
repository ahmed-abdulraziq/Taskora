<?php

namespace App\Domain\Hiring\Models;

use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Hiring\Enums\JobKind;
use App\Domain\Hiring\Enums\JobPlace;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A job the company is hiring for, on its public jobs page while it's
 * open.
 *
 * @property int $id
 * @property int $company_id
 * @property string $title
 * @property string $description
 * @property JobKind $kind
 * @property JobPlace $place
 * @property string|null $city
 * @property string|null $pay
 * @property int|null $department_id
 * @property int|null $owner_id
 * @property list<array{id: string, label: string, type: string, required: bool, options: list<string>}> $questions
 * @property bool $open
 * @property CarbonImmutable|null $closes_on
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property-read Department|null $department
 * @property-read User|null $owner
 */
class JobOpening extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'title', 'description', 'kind', 'place', 'city', 'pay', 'department_id', 'owner_id', 'questions', 'open', 'closes_on', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'kind' => JobKind::class,
            'place' => JobPlace::class,
            'department_id' => 'integer',
            'owner_id' => 'integer',
            'questions' => 'array',
            'open' => 'boolean',
            'closes_on' => 'immutable_date',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Named for the {application} route parameter.
     *
     * @return HasMany<JobApplication, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }
}
