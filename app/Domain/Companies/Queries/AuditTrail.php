<?php

namespace App\Domain\Companies\Queries;

use App\Domain\Companies\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;

/**
 * The company's audit log for Owners and Admins (H10): filter by person,
 * action and dates, read each change in a line, export as CSV.
 */
class AuditTrail
{
    /** Ids in an entry's data that name a person. */
    private const PEOPLE = ['user_id' => 'user', 'author_id' => 'author'];

    /**
     * @param  array{user_id?: int|null, action?: string|null, from?: string|null, to?: string|null}  $filters
     * @return CursorPaginator<int, AuditLog>
     */
    public function page(array $filters, int $perPage = 50): CursorPaginator
    {
        return $this->query($filters)->with('user')->orderByDesc('id')->cursorPaginate($perPage);
    }

    /**
     * The actions the company's log has, to filter by.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function actions(): array
    {
        return AuditLog::query()->distinct()->orderBy('action')->pluck('action')
            ->map(fn ($action) => ['value' => (string) $action, 'label' => $this->label((string) $action)])
            ->values()
            ->all();
    }

    public function label(string $action): string
    {
        $key = 'audit.actions.'.$action;
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : $action;
    }

    /**
     * What changed, in one line of the reader's language.
     *
     * @param  array<int, string>  $names  people's names by id, from namesFor()
     */
    public function details(AuditLog $log, array $names): string
    {
        $data = $log->data ?? [];
        $replace = [];

        foreach ($data as $key => $value) {
            if (is_scalar($value)) {
                $replace[$key] = (string) $value;
            }
        }

        foreach (self::PEOPLE as $id => $as) {
            if (isset($data[$id]) && is_numeric($data[$id])) {
                $replace[$as] = $names[(int) $data[$id]] ?? '#'.$data[$id];
            }
        }

        foreach (['from', 'to', 'role'] as $key) {
            if ($log->action !== 'company.ownership_transferred' && isset($data[$key]) && is_string($data[$key])) {
                $replace[$key] = $this->translated('companies.roles.'.$data[$key], $data[$key]);
            }
        }

        if (isset($data['level']) && is_string($data['level'])) {
            $replace['level'] = $this->translated('files.levels.'.$data['level'], $data['level']);
        }

        if (isset($data['service']) && is_string($data['service'])) {
            $replace['service'] = $this->translated('integrations.services.'.$data['service'], $data['service']);
        }

        if (isset($data['fields']) && is_array($data['fields'])) {
            $prefix = match ($log->action) {
                'company.updated' => 'companies.fields.',
                'erp.settings_updated' => 'erp.fields.',
                default => 'integrations.fields.',
            };
            $replace['fields'] = implode(', ', array_map(
                fn ($field) => $this->translated($prefix.$field, (string) $field),
                array_filter($data['fields'], 'is_string'),
            ));
        }

        if ($log->action === 'company.sign_in_rules') {
            foreach (['join' => 'companies.security.join_policies.', 'sso' => 'companies.security.providers.'] as $key => $prefix) {
                if (isset($data[$key]) && is_string($data[$key])) {
                    $replace[$key] = $this->translated($prefix.$data[$key], $data[$key]);
                }
            }
        }

        if (array_key_exists('on', $data)) {
            $replace['state'] = $this->translated($data['on'] ? 'audit.on' : 'audit.off', '');
        }

        $key = 'audit.details.'.$log->action;
        $line = __($key, $replace);

        return is_string($line) && $line !== $key ? $line : '';
    }

    /**
     * Names of the people the entries' data points at, in one query.
     *
     * @param  iterable<AuditLog>  $logs
     * @return array<int, string>
     */
    public function namesFor(iterable $logs): array
    {
        $ids = [];

        foreach ($logs as $log) {
            foreach (array_keys(self::PEOPLE) as $key) {
                if (isset($log->data[$key]) && is_numeric($log->data[$key])) {
                    $ids[] = (int) $log->data[$key];
                }
            }
        }

        if ($ids === []) {
            return [];
        }

        /** @var array<int, string> $names */
        $names = User::query()->whereIn('id', array_unique($ids))->pluck('name', 'id')->all();

        return $names;
    }

    /**
     * @param  array{user_id?: int|null, action?: string|null, from?: string|null, to?: string|null}  $filters
     * @return LazyCollection<int, array<int, string>>
     */
    public function csvRows(array $filters): LazyCollection
    {
        $header = LazyCollection::make([[
            __('audit.csv.when'), __('audit.csv.person'), __('audit.csv.action'), __('audit.csv.details'), __('audit.csv.ip'),
        ]]);

        $rows = LazyCollection::make(function () use ($filters) {
            // Newest first, 500 at a time, with the names each batch needs.
            foreach ($this->query($filters)->with('user')->lazyByIdDesc(500)->chunk(500) as $chunk) {
                $names = $this->namesFor($chunk);

                foreach ($chunk as $log) {
                    yield [
                        (string) $log->created_at?->toDateTimeString(),
                        (string) ($log->user->name ?? ''),
                        $this->label($log->action),
                        $this->details($log, $names),
                        (string) $log->ip,
                    ];
                }
            }
        });

        /** @var LazyCollection<int, array<int, string>> $all */
        $all = $header->concat($rows);

        return $all;
    }

    /**
     * @param  array{user_id?: int|null, action?: string|null, from?: string|null, to?: string|null}  $filters
     * @return Builder<AuditLog>
     */
    private function query(array $filters): Builder
    {
        $query = AuditLog::query();

        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (! empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }

        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        return $query;
    }

    private function translated(string $key, string $fallback): string
    {
        $text = __($key);

        return is_string($text) && $text !== $key ? $text : $fallback;
    }
}
