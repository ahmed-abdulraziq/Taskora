<?php

namespace App\Domain\GitHub\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use App\Domain\GitHub\Enums\RepositoryEventKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Something that happened in a repository linked to a project. The
 * interface builds the sentence in the reader's language.
 *
 * @property int $id
 * @property int $company_id
 * @property int $project_id
 * @property RepositoryEventKind $kind
 * @property string $repository
 * @property string|null $ref
 * @property string|null $title
 * @property string|null $url
 * @property string|null $author
 * @property array{count?: int, commits?: list<array{sha: string, title: string, url: string, author: string|null}>, excerpt?: string}|null $details
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class GitHubEvent extends Model
{
    use BelongsToCompany;

    protected $table = 'github_events';

    protected $fillable = ['company_id', 'project_id', 'kind', 'repository', 'ref', 'title', 'url', 'author', 'details'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'project_id' => 'integer',
            'kind' => RepositoryEventKind::class,
            'details' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * What the project's GitHub tab shows.
     *
     * @return array<string, mixed>
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'repository' => $this->repository,
            'ref' => $this->ref,
            'title' => $this->title,
            'url' => $this->url,
            'author' => $this->author,
            'count' => $this->details['count'] ?? null,
            'commits' => $this->details['commits'] ?? [],
            'excerpt' => $this->details['excerpt'] ?? null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
