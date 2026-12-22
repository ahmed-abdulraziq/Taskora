<?php

namespace App\Support\Health;

use App\Domain\Files\Support\FileStorage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * What /up checks (H15): the database, the cache and the files disk
 * answer, and, with TASKORA_HEALTH_HEARTBEATS on, the scheduler and the
 * queue worker ran in the last few minutes. An uptime monitor on /up then
 * hears about any of them stopping.
 */
class Health
{
    /** The parts that send a heartbeat, every minute. */
    public const HEARTBEATS = ['scheduler', 'queue'];

    private const BEAT = 'health:beat:';

    public function __construct(private FileStorage $storage) {}

    /**
     * Each check's problem, or null when it's fine.
     *
     * @return array<string, string|null>
     */
    public function check(): array
    {
        $results = [
            'database' => $this->attempt(fn () => DB::select('select 1')),
            'cache' => $this->attempt(function () {
                $value = Str::random(16);
                Cache::put('health:probe', $value, 60);

                if (Cache::get('health:probe') !== $value) {
                    throw new RuntimeException('It did not keep a value.');
                }
            }),
            'files' => $this->attempt(function () {
                $disk = $this->storage->disk();

                if (! $disk->put('health/probe', 'ok')) {
                    throw new RuntimeException('Could not write to the "'.$this->storage->diskName().'" disk.');
                }

                $disk->delete('health/probe');
            }),
        ];

        if (config('taskora.health.heartbeats')) {
            foreach (self::HEARTBEATS as $name) {
                $results[$name] = $this->attempt(fn () => $this->ensureRecent($name));
            }
        }

        return $results;
    }

    /**
     * For /up: throws, naming what's wrong, so it answers 500.
     */
    public function ensureHealthy(): void
    {
        $problems = array_filter($this->check());

        if ($problems !== []) {
            throw new RuntimeException('Health check failed: '.collect($problems)
                ->map(fn (string $problem, string $name) => "{$name}: {$problem}")
                ->implode('; '));
        }
    }

    public function beat(string $name): void
    {
        Cache::forever(self::BEAT.$name, now()->getTimestamp());
    }

    public function lastBeat(string $name): ?Carbon
    {
        $at = Cache::get(self::BEAT.$name);

        return is_int($at) ? Carbon::createFromTimestamp($at) : null;
    }

    private function ensureRecent(string $name): void
    {
        $last = $this->lastBeat($name);
        $max = max(1, (int) config('taskora.health.max_minutes', 5));

        if (! $last) {
            throw new RuntimeException('No heartbeat yet.');
        }

        if ($last->lt(now()->subMinutes($max))) {
            throw new RuntimeException('Last heartbeat '.(int) $last->diffInMinutes(now()).' minutes ago.');
        }
    }

    private function attempt(callable $check): ?string
    {
        try {
            $check();

            return null;
        } catch (Throwable $e) {
            return Str::limit($e->getMessage(), 300);
        }
    }
}
