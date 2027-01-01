<?php

namespace App\Domain\Hiring\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Hiring\Enums\HiringStage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an application's history: a stage it moved to, or what
 * someone wrote about a call or an interview.
 *
 * @property int $id
 * @property int $company_id
 * @property int $job_application_id
 * @property int|null $user_id
 * @property HiringStage|null $stage
 * @property string|null $body
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class JobApplicationNote extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'job_application_id', 'user_id', 'stage', 'body'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'job_application_id' => 'integer',
            'user_id' => 'integer',
            'stage' => HiringStage::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
