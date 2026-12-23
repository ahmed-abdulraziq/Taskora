<?php

namespace App\Domain\GitHub\Enums;

enum LinkKind: string
{
    case PullRequest = 'pull_request';
    case Commit = 'commit';
}
