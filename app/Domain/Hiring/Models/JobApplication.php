<?php

namespace App\Domain\Hiring\Models;

use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Hiring\Enums\HiringStage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone who applied to a job, and how far they got.
 *
 * @property int $id
 * @property int $company_id
 * @property int $job_opening_id
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string|null $link
 * @property string|null $message
 * @property list<array{label: string, answer: string}> $answers
 * @property string $cv_disk
 * @property string $cv_path
 * @property string $cv_name
 * @property string|null $cv_mime
 * @property int $cv_size
 * @property HiringStage $stage
 * @property int|null $invitation_id
 * @property CarbonImmutable|null $created_at
 * @property-read JobOpening $job
 * @property-read Invitation|null $invitation
 */
class JobApplication extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'job_opening_id', 'name', 'email', 'phone', 'link', 'message', 'answers', 'cv_disk', 'cv_path', 'cv_name', 'cv_mime', 'cv_size', 'stage', 'invitation_id'];

    protected $hidden = ['cv_disk', 'cv_path'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'job_opening_id' => 'integer',
            'answers' => 'array',
            'cv_size' => 'integer',
            'stage' => HiringStage::class,
            'invitation_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<JobOpening, $this>
     */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class, 'job_opening_id');
    }

    /**
     * @return BelongsTo<Invitation, $this>
     */
    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }

    /**
     * @return HasMany<JobApplicationNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(JobApplicationNote::class);
    }
}
