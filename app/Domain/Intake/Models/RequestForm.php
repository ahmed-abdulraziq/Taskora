<?php

namespace App\Domain\Intake\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\Intake\Enums\FormTarget;
use App\Domain\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A form anyone with its link can fill in. Every answer becomes a
 * possible client, or a task in a project.
 *
 * @property int $id
 * @property int $company_id
 * @property string $token
 * @property string $name
 * @property string|null $intro
 * @property string|null $thanks
 * @property FormTarget $target
 * @property int|null $project_id
 * @property int|null $owner_id
 * @property array<string, string> $asks
 * @property list<array{id: string, label: string, type: string, required: bool, options: list<string>}> $questions
 * @property bool $open
 * @property int|null $created_by
 * @property-read Project|null $project
 * @property-read User|null $owner
 * @property-read int|null $entries_count
 */
class RequestForm extends Model
{
    use BelongsToCompany;

    /** What a form can ask besides the name and the message, and how. */
    public const ASKS = ['email', 'phone', 'organization'];

    public const MODES = ['required', 'optional', 'hidden'];

    public const MAX_QUESTIONS = 15;

    protected $fillable = ['company_id', 'token', 'name', 'intro', 'thanks', 'target', 'project_id', 'owner_id', 'asks', 'questions', 'open', 'created_by'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'target' => FormTarget::class,
            'project_id' => 'integer',
            'owner_id' => 'integer',
            'asks' => 'array',
            'questions' => 'array',
            'open' => 'boolean',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<FormEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(FormEntry::class);
    }
}
