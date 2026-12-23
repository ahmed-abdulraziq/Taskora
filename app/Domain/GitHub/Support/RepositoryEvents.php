<?php

namespace App\Domain\GitHub\Support;

use App\Domain\GitHub\Enums\RepositoryEventKind as Kind;
use Illuminate\Support\Str;

/**
 * Turns a GitHub delivery into what happened in the repository, or null
 * when it isn't news: a label, an edit, or something another delivery
 * already says.
 *
 * @phpstan-type EventData array{kind: Kind, ref: string|null, title: string|null, url: string|null, author: string|null, details: array<string, mixed>|null}
 */
class RepositoryEvents
{
    /** Commits kept from one push; the rest are counted. */
    public const COMMITS = 20;

    /**
     * @param  array<string, mixed>  $payload
     * @return EventData|null
     */
    public function read(string $event, array $payload): ?array
    {
        $action = Payload::text(data_get($payload, 'action'), 40);

        return match ($event) {
            'push' => $this->push($payload),
            'create', 'delete' => $this->reference($event, $payload),
            'pull_request' => $this->pullRequest($action, $payload),
            'pull_request_review' => $this->review($action, $payload),
            'issues' => $this->issue($action, $payload),
            'issue_comment' => $this->comment($action, $payload),
            'commit_comment' => $this->commitComment($action, $payload),
            'release' => $this->release($action, $payload),
            'workflow_run' => $this->workflow($action, $payload),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return EventData|null
     */
    private function push(array $payload): ?array
    {
        $ref = Payload::text(data_get($payload, 'ref'), 255);

        // Tags and deleted branches come as create and delete.
        if (! str_starts_with($ref, 'refs/heads/') || data_get($payload, 'deleted') === true) {
            return null;
        }

        $all = data_get($payload, 'commits');
        $all = is_array($all) ? array_values($all) : [];
        $forced = data_get($payload, 'forced') === true;

        // A new branch with nothing new on it comes as create.
        if ($all === [] && ! $forced) {
            return null;
        }

        $commits = [];

        // The newest first, as GitHub lists them.
        foreach (array_slice(array_reverse($all), 0, self::COMMITS) as $commit) {
            $sha = Payload::text(data_get($commit, 'id'), 64);

            if (preg_match('/^[0-9a-f]{7,64}$/', $sha)) {
                $commits[] = [
                    'sha' => substr($sha, 0, 7),
                    'title' => Payload::firstLine(data_get($commit, 'message'), 200) ?: substr($sha, 0, 7),
                    'url' => Payload::url(data_get($commit, 'url')),
                    'author' => Payload::text(data_get($commit, 'author.username') ?? data_get($commit, 'author.name'), 100) ?: null,
                ];
            }
        }

        return $this->event(
            $forced ? Kind::ForcePushed : Kind::Pushed,
            $payload,
            ref: substr($ref, 11),
            title: Payload::firstLine(data_get($payload, 'head_commit.message'), 490),
            url: data_get($payload, 'compare'),
            details: ['count' => count($all), 'commits' => $commits],
        );
    }

    /**
     * A branch or tag made or deleted.
     *
     * @param  array<string, mixed>  $payload
     * @return EventData|null
     */
    private function reference(string $event, array $payload): ?array
    {
        $kind = match ([$event, data_get($payload, 'ref_type')]) {
            ['create', 'branch'] => Kind::BranchCreated,
            ['create', 'tag'] => Kind::TagCreated,
            ['delete', 'branch'] => Kind::BranchDeleted,
            ['delete', 'tag'] => Kind::TagDeleted,
            default => null,
        };
        $ref = Payload::text(data_get($payload, 'ref'), 255);

        if ($kind === null || $ref === '') {
            return null;
        }

        $page = Payload::url(data_get($payload, 'repository.html_url'));
        $path = implode('/', array_map(rawurlencode(...), explode('/', $ref)));

        return $this->event($kind, $payload, ref: $ref, url: $page !== '' && $event === 'create' ? "{$page}/tree/{$path}" : $page);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return EventData|null
     */
    private function pullRequest(string $action, array $payload): ?array
    {
        $kind = match ($action) {
            'opened' => Kind::PullRequestOpened,
            'ready_for_review' => Kind::PullRequestReady,
            'reopened' => Kind::PullRequestReopened,
            'closed' => data_get($payload, 'pull_request.merged') === true ? Kind::PullRequestMerged : Kind::PullRequestClosed,
            default => null,
        };

        return $kind ? $this->numbered($kind, $payload, 'pull_request') : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return EventData|null
     */
    private function review(string $action, array $payload): ?array
    {
        if ($action !== 'submitted') {
            return null;
        }

        $kind = match (strtolower(Payload::text(data_get($payload, 'review.state'), 40))) {
            'approved' => Kind::PullRequestApproved,
            'changes_requested' => Kind::ChangesRequested,
            'commented' => Kind::PullRequestReviewed,
            default => null,
        };

        return $kind ? $this->numbered($kind, $payload, 'pull_request', 'review') : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return EventData|null
     */
    private function issue(string $action, array $payload): ?array
    {
        $kind = match ($action) {
            'opened' => Kind::IssueOpened,
            'closed' => Kind::IssueClosed,
            'reopened' => Kind::IssueReopened,
            default => null,
        };

        return $kind ? $this->numbered($kind, $payload, 'issue') : null;
    }

    /**
     * GitHub sends a pull request's comments as an issue's.
     *
     * @param  array<string, mixed>  $payload
     * @return EventData|null
     */
    private function comment(string $action, array $payload): ?array
    {
        if ($action !== 'created') {
            return null;
        }

        $kind = data_get($payload, 'issue.pull_request') !== null ? Kind::PullRequestCommented : Kind::IssueCommented;

        return $this->numbered($kind, $payload, 'issue', 'comment');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return EventData|null
     */
    private function commitComment(string $action, array $payload): ?array
    {
        return $action !== 'created' ? null : $this->event(
            Kind::CommitCommented,
            $payload,
            ref: substr(Payload::text(data_get($payload, 'comment.commit_id'), 64), 0, 7),
            url: data_get($payload, 'comment.html_url'),
            details: $this->excerpt(data_get($payload, 'comment.body')),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return EventData|null
     */
    private function release(string $action, array $payload): ?array
    {
        return $action !== 'published' ? null : $this->event(
            Kind::Released,
            $payload,
            ref: Payload::text(data_get($payload, 'release.tag_name'), 255),
            title: Payload::text(data_get($payload, 'release.name'), 490),
            url: data_get($payload, 'release.html_url'),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return EventData|null
     */
    private function workflow(string $action, array $payload): ?array
    {
        $kind = match ($action === 'completed' ? data_get($payload, 'workflow_run.conclusion') : null) {
            'success' => Kind::WorkflowPassed,
            'failure', 'timed_out', 'startup_failure' => Kind::WorkflowFailed,
            default => null,
        };

        return $kind === null ? null : $this->event(
            $kind,
            $payload,
            ref: Payload::text(data_get($payload, 'workflow_run.head_branch'), 255),
            title: Payload::text(data_get($payload, 'workflow_run.name'), 490),
            url: data_get($payload, 'workflow_run.html_url'),
        );
    }

    /**
     * Something about a pull request or issue, linked to the comment or
     * review when it is about one.
     *
     * @param  array<string, mixed>  $payload
     * @return EventData|null
     */
    private function numbered(Kind $kind, array $payload, string $subject, ?string $note = null): ?array
    {
        $number = data_get($payload, $subject.'.number');

        return ! is_int($number) || $number < 1 ? null : $this->event(
            $kind,
            $payload,
            ref: '#'.$number,
            title: Payload::text(data_get($payload, $subject.'.title'), 490),
            url: data_get($payload, ($note ?? $subject).'.html_url'),
            details: $note !== null ? $this->excerpt(data_get($payload, $note.'.body')) : null,
        );
    }

    /**
     * @return array{excerpt: string}|null
     */
    private function excerpt(mixed $body): ?array
    {
        $text = Str::squish(Payload::text($body, 2000));

        return $text !== '' ? ['excerpt' => Str::limit($text, 200)] : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $details
     * @return EventData
     */
    private function event(Kind $kind, array $payload, string $ref = '', string $title = '', mixed $url = null, ?array $details = null): array
    {
        return [
            'kind' => $kind,
            'ref' => $ref ?: null,
            'title' => $title ?: null,
            'url' => Payload::url($url) ?: null,
            'author' => Payload::text(data_get($payload, 'sender.login') ?? data_get($payload, 'pusher.name'), 100) ?: null,
            'details' => $details,
        ];
    }
}
