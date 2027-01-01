<?php

namespace App\Http\Requests\Meetings;

use App\Domain\Meetings\Enums\AttendeeResponse;
use App\Domain\Meetings\Enums\MeetingProvider;
use App\Domain\Meetings\Enums\Recurrence;
use Illuminate\Validation\Rule;

/**
 * Validation for meetings, shared by the web app and the API.
 */
class MeetingRules
{
    /**
     * @return array<string, mixed>
     */
    public static function meeting(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'title' => [$required, 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'project_id' => $partial ? ['prohibited'] : ['nullable', 'integer'],
            'starts_at' => [$required, 'date'],
            'duration_minutes' => [$required, 'integer', 'min:5', 'max:720'],
            'provider' => [$partial ? 'sometimes' : 'nullable', Rule::in(MeetingProvider::values())],
            'location' => ['nullable', 'string', 'max:200'],
            'join_url' => ['nullable', 'url:http,https', 'max:2048'],
            'attendee_ids' => ['sometimes', 'array', 'max:200'],
            'attendee_ids.*' => ['integer'],
            'guest_emails' => ['sometimes', 'array', 'max:50'],
            'guest_emails.*' => ['email:rfc', 'max:255'],
            'agenda' => $partial ? ['prohibited'] : ['sometimes', 'array', 'max:50'],
            'agenda.*' => ['nullable', 'string', 'max:200'],
            'recurrence' => $partial ? ['prohibited'] : ['nullable', 'array'],
            'recurrence.frequency' => ['nullable', Rule::in(Recurrence::values())],
            'recurrence.until' => ['required_with:recurrence.frequency', 'nullable', 'date_format:Y-m-d'],
            'recurrence.except_dates' => ['sometimes', 'array', 'max:100'],
            'recurrence.except_dates.*' => ['date_format:Y-m-d'],
            'scope' => $partial ? ['sometimes', Rule::in(['one', 'following'])] : ['prohibited'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function respond(): array
    {
        return [
            'response' => ['required', Rule::in(AttendeeResponse::answers())],
            'following' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function agenda(): array
    {
        return [
            'items' => ['present', 'array', 'max:50'],
            'items.*.title' => ['required', 'string', 'max:200'],
            'items.*.duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function minutes(): array
    {
        return [
            'minutes' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'decisions' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function summaryText(): array
    {
        // With a captions file's times still in it.
        return ['text' => ['required', 'string', 'max:600000']];
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(): array
    {
        return [
            ...self::minutes(),
            'items' => ['sometimes', 'array', 'max:50'],
            'items.*.title' => ['required', 'string', 'max:200'],
            'items.*.assignee_id' => ['sometimes', 'nullable', 'integer'],
            'items.*.due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function actionItem(bool $partial = false): array
    {
        return [
            'title' => [$partial ? 'sometimes' : 'required', 'string', 'max:200'],
            'assignee_id' => ['sometimes', 'nullable', 'integer'],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function attendance(): array
    {
        return [
            'attendees' => ['required', 'array', 'max:250'],
            'attendees.*.id' => ['required', 'integer'],
            'attendees.*.attended' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function logTime(): array
    {
        return [
            'task_id' => ['required', 'integer'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:720'],
        ];
    }
}
