<?php

namespace App\Domain\Chat\Support;

use App\Domain\Chat\Models\Conversation;
use App\Domain\Companies\Enums\MemberStatus;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Models\User;

/**
 * Who may listen on the live update channels (routes/channels.php). Each
 * check runs inside the channel's company, for its active members only.
 */
class ChatChannels
{
    public function __construct(private CurrentCompany $current, private ChatAccess $access) {}

    public function chat(User $user, int $companyId, int $conversationId): bool
    {
        return (bool) $this->asMemberOf($user, $companyId, function () use ($user, $conversationId) {
            $conversation = Conversation::query()->find($conversationId);

            return $conversation !== null && $this->access->canView($user, $conversation);
        });
    }

    public function user(User $user, int $companyId, int $userId): bool
    {
        return $user->id === $userId && (bool) $this->asMemberOf($user, $companyId, fn () => true);
    }

    /**
     * @return array{id: int, name: string, avatar_url: string|null}|false
     */
    public function online(User $user, int $companyId): array|false
    {
        /** @var array{id: int, name: string, avatar_url: string|null}|false */
        return $this->asMemberOf($user, $companyId, fn () => [
            'id' => $user->id,
            'name' => $user->name,
            'avatar_url' => $user->avatar_url,
        ]);
    }

    private function asMemberOf(User $user, int $companyId, callable $check): mixed
    {
        $company = Company::query()->find($companyId);
        $membership = $company?->memberships()->where('user_id', $user->id)->where('status', MemberStatus::Active)->first();

        if (! $company || ! $membership) {
            return false;
        }

        $this->access->flush();

        try {
            return $this->current->runAs($company, function () use ($company, $membership, $check) {
                $this->current->set($company, $membership);

                return $check();
            });
        } finally {
            $this->access->flush();
        }
    }
}
