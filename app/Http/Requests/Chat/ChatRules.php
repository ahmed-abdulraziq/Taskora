<?php

namespace App\Http\Requests\Chat;

use App\Domain\Chat\Enums\ChatRole;
use App\Domain\Chat\Enums\RoomCreators;
use App\Domain\Chat\Enums\RoomVisibility;
use App\Domain\Chat\Models\MessageReaction;
use App\Domain\Chat\Support\ChatSettings;
use App\Rules\FileSizeLimit;
use Illuminate\Validation\Rule;

/**
 * Validation for chat, shared by the web app and the API.
 */
class ChatRules
{
    /**
     * @return array<string, mixed>
     */
    public static function direct(): array
    {
        return ['user_id' => ['required', 'integer']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function group(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:7'],
            'user_ids.*' => ['integer'],
            'name' => ['nullable', 'string', 'max:80'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function room(bool $partial = false): array
    {
        return [
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'visibility' => [$partial ? 'sometimes' : 'required', Rule::enum(RoomVisibility::class)],
            'member_ids' => $partial ? ['prohibited'] : ['sometimes', 'array', 'max:500'],
            'member_ids.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function members(): array
    {
        return [
            'user_ids' => ['required', 'array', 'min:1', 'max:200'],
            'user_ids.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function role(): array
    {
        return ['role' => ['required', Rule::enum(ChatRole::class)]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function message(bool $partial = false): array
    {
        if ($partial) {
            return ['body' => ['present', 'nullable', 'string', 'max:4000']];
        }

        return [
            'body' => ['nullable', 'string', 'max:4000'],
            'parent_id' => ['nullable', 'integer'],
            'mentions' => ['sometimes', 'array', 'max:50'],
            'mentions.*' => ['integer'],
            'mention_room' => ['sometimes', 'boolean'],
            'files' => ['sometimes', 'array', 'max:10', FileSizeLimit::forCurrentCompany()],
            'files.*' => ['file'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function reaction(): array
    {
        return ['emoji' => ['required', 'string', Rule::in(MessageReaction::EMOJIS)]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function task(): array
    {
        return [
            'project_id' => ['required', 'integer'],
            'title' => ['nullable', 'string', 'max:200'],
            'assignee_id' => ['nullable', 'integer'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        return [
            'room_creators' => ['required', Rule::enum(RoomCreators::class)],
            'retention_days' => ['nullable', 'integer', Rule::in(ChatSettings::RETENTION_DAYS)],
            'guests' => ['required', 'boolean'],
        ];
    }
}
