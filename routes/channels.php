<?php

use App\Domain\Chat\Support\ChatChannels;
use App\Domain\Collaboration\Support\ProjectChannels;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Live update channels (T-404, for chat)
|--------------------------------------------------------------------------
|
| Every channel name starts with the company's id, and each check is made
| inside that company: someone outside it can't listen in. Events carry
| only ids; the app loads the content through the normal pages.
|
*/

// One chat's messages.
Broadcast::channel('company.{companyId}.chat.{conversationId}', fn (User $user, int $companyId, int $conversationId) => app(ChatChannels::class)->chat($user, $companyId, $conversationId));

// A person's own updates: their chat list and unread counts.
Broadcast::channel('company.{companyId}.user.{userId}', fn (User $user, int $companyId, int $userId) => app(ChatChannels::class)->user($user, $companyId, $userId));

// Who is online in the company (presence).
Broadcast::channel('company.{companyId}.online', fn (User $user, int $companyId) => app(ChatChannels::class)->online($user, $companyId));

// A project's Board, list, comments and activity (T-404).
Broadcast::channel('company.{companyId}.project.{projectId}', fn (User $user, int $companyId, int $projectId) => app(ProjectChannels::class)->project($user, $companyId, $projectId));
