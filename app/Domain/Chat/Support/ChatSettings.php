<?php

namespace App\Domain\Chat\Support;

use App\Domain\Chat\Enums\RoomCreators;
use App\Domain\Companies\Models\Company;

/**
 * A company's chat settings (T-414), kept in companies.settings['chat']:
 * who may create rooms, how long messages are kept, and whether Guests can
 * chat at all.
 */
class ChatSettings
{
    public const KEY = 'chat';

    /** Allowed retention choices, in days. Null keeps messages forever. */
    public const RETENTION_DAYS = [30, 90, 180, 365, 730];

    /**
     * @return array{room_creators: RoomCreators, retention_days: int|null, guests: bool}
     */
    public function for(Company $company): array
    {
        /** @var array<string, mixed> $saved */
        $saved = (array) (($company->settings ?? [])[self::KEY] ?? []);
        $retention = isset($saved['retention_days']) && is_numeric($saved['retention_days']) ? (int) $saved['retention_days'] : null;

        return [
            'room_creators' => RoomCreators::tryFrom((string) ($saved['room_creators'] ?? '')) ?? RoomCreators::Everyone,
            'retention_days' => in_array($retention, self::RETENTION_DAYS, true) ? $retention : null,
            'guests' => (bool) ($saved['guests'] ?? true),
        ];
    }

    /**
     * @param  array{room_creators: RoomCreators, retention_days: int|null, guests: bool}  $settings
     */
    public function save(Company $company, array $settings): void
    {
        $company->settings = [...($company->settings ?? []), self::KEY => [
            'room_creators' => $settings['room_creators']->value,
            'retention_days' => $settings['retention_days'],
            'guests' => $settings['guests'],
        ]];
        $company->save();
    }

    /**
     * @return array{room_creators: string, retention_days: int|null, guests: bool}
     */
    public function present(Company $company): array
    {
        $s = $this->for($company);

        return ['room_creators' => $s['room_creators']->value, 'retention_days' => $s['retention_days'], 'guests' => $s['guests']];
    }
}
