<?php

namespace App\Domain\GitHub\Enums;

/**
 * What can happen in a repository linked to a project.
 */
enum RepositoryEventKind: string
{
    case Pushed = 'pushed';
    case ForcePushed = 'force_pushed';
    case BranchCreated = 'branch_created';
    case BranchDeleted = 'branch_deleted';
    case TagCreated = 'tag_created';
    case TagDeleted = 'tag_deleted';
    case PullRequestOpened = 'pull_request_opened';
    case PullRequestReady = 'pull_request_ready';
    case PullRequestMerged = 'pull_request_merged';
    case PullRequestClosed = 'pull_request_closed';
    case PullRequestReopened = 'pull_request_reopened';
    case PullRequestApproved = 'pull_request_approved';
    case ChangesRequested = 'changes_requested';
    case PullRequestReviewed = 'pull_request_reviewed';
    case PullRequestCommented = 'pull_request_commented';
    case IssueOpened = 'issue_opened';
    case IssueClosed = 'issue_closed';
    case IssueReopened = 'issue_reopened';
    case IssueCommented = 'issue_commented';
    case CommitCommented = 'commit_commented';
    case Released = 'released';
    case WorkflowPassed = 'workflow_passed';
    case WorkflowFailed = 'workflow_failed';

    /**
     * Whether the project's members hear about it. A workflow that passed
     * only shows on the project's GitHub tab: it follows every push.
     */
    public function notifies(): bool
    {
        return $this !== self::WorkflowPassed;
    }
}
