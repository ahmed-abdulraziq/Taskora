<?php

namespace App\Support\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Writes the database to a file and loads it back, for backups (H15):
 * mysqldump and mysql for MySQL and MariaDB, a copy of the file for
 * SQLite. The MySQL password goes in a private options file, never on the
 * command line.
 */
class DatabaseDump
{
    /**
     * Tables whose rows come and go by themselves, left out of the counts
     * a restore is checked against.
     */
    private const VOLATILE = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches'];

    public function connection(): Connection
    {
        $connection = DB::connection(config('taskora.backup.connection') ?: null);

        if (! $connection instanceof Connection) {
            throw new RuntimeException('Backups need a database connection.');
        }

        return $connection;
    }

    public function driver(): string
    {
        return $this->connection()->getDriverName();
    }

    /**
     * Writes the database to a file in $directory.
     *
     * @return string the file's name
     */
    public function dump(string $directory): string
    {
        return match ($this->driver()) {
            'mysql', 'mariadb' => $this->dumpMysql($directory, 'database.sql'),
            'sqlite' => $this->dumpSqlite($directory, 'database.sqlite'),
            default => throw new RuntimeException('Backups support MySQL, MariaDB and SQLite, not '.$this->driver().'.'),
        };
    }

    /**
     * Replaces the whole database with a dump.
     */
    public function load(string $path): void
    {
        $driver = $this->driver();

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $this->loadMysql($path);
        } elseif ($driver === 'sqlite') {
            $this->loadSqlite($path);
        } else {
            throw new RuntimeException('Backups support MySQL, MariaDB and SQLite, not '.$driver.'.');
        }
    }

    /**
     * Each table's rows, to check a restore against.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $connection = $this->connection();
        $schema = $connection->getSchemaBuilder();
        $counts = [];

        foreach ($schema->getTableListing($schema->getCurrentSchemaListing(), false) as $table) {
            if (! in_array($table, self::VOLATILE, true)) {
                $counts[$table] = $connection->table($table)->count();
            }
        }

        ksort($counts);

        return $counts;
    }

    /**
     * The newest migration the database has run.
     */
    public function lastMigration(): ?string
    {
        $table = (string) config('database.migrations.table', 'migrations');
        $connection = $this->connection();

        if (! $connection->getSchemaBuilder()->hasTable($table)) {
            return null;
        }

        $migration = $connection->table($table)->orderByDesc('id')->value('migration');

        return is_string($migration) ? $migration : null;
    }

    private function dumpMysql(string $directory, string $file): string
    {
        $options = array_values(array_filter(explode(' ', (string) config('taskora.backup.mysqldump_options'))));

        $this->withOptionsFile(function (string $optionsFile) use ($options, $directory, $file) {
            $this->run([
                (string) config('taskora.backup.mysqldump', 'mysqldump'),
                '--defaults-extra-file='.$optionsFile,
                '--single-transaction',
                '--quick',
                '--no-tablespaces',
                '--hex-blob',
                '--default-character-set=utf8mb4',
                ...$options,
                '--result-file='.$directory.'/'.$file,
                $this->connection()->getDatabaseName(),
            ]);
        });

        return $file;
    }

    private function loadMysql(string $path): void
    {
        $schema = $this->connection()->getSchemaBuilder();
        $schema->dropAllViews();
        $schema->dropAllTables();

        $input = fopen($path, 'rb');

        if ($input === false) {
            throw new RuntimeException('Could not read the database dump.');
        }

        try {
            $this->withOptionsFile(function (string $optionsFile) use ($input) {
                $this->run([
                    (string) config('taskora.backup.mysql', 'mysql'),
                    '--defaults-extra-file='.$optionsFile,
                    '--default-character-set=utf8mb4',
                    $this->connection()->getDatabaseName(),
                ], $input);
            });
        } finally {
            fclose($input);
        }
    }

    private function dumpSqlite(string $directory, string $file): string
    {
        $this->sqliteFile();
        $this->connection()->statement('VACUUM INTO ?', [$directory.'/'.$file]);

        return $file;
    }

    private function loadSqlite(string $path): void
    {
        $database = $this->sqliteFile();
        DB::purge($this->connection()->getName());

        foreach (['-wal', '-shm', '-journal'] as $suffix) {
            if (is_file($database.$suffix)) {
                unlink($database.$suffix);
            }
        }

        if (! copy($path, $database)) {
            throw new RuntimeException('Could not replace the SQLite database file.');
        }
    }

    private function sqliteFile(): string
    {
        $database = $this->connection()->getDatabaseName();

        if ($database === ':memory:' || str_contains($database, 'mode=memory')) {
            throw new RuntimeException('An in-memory SQLite database cannot be backed up.');
        }

        return $database;
    }

    /**
     * Runs $callback with a MySQL options file holding the connection's
     * address and credentials, readable by this user only.
     *
     * @param  callable(string): void  $callback
     */
    private function withOptionsFile(callable $callback): void
    {
        $config = $this->connection()->getConfig();
        $host = $config['host'] ?? null;
        $values = [
            'user' => $config['username'] ?? null,
            'password' => $config['password'] ?? null,
            'host' => is_array($host) ? reset($host) : $host,
            'port' => $config['port'] ?? null,
            'socket' => $config['unix_socket'] ?? null,
            'ssl-ca' => config('taskora.backup.mysql_ssl_ca'),
        ];
        $lines = ['[client]'];

        foreach ($values as $key => $value) {
            if (is_scalar($value) && (string) $value !== '') {
                $lines[] = $key.' = "'.addcslashes((string) $value, '"\\').'"';
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'taskora-mysql-');

        if ($path === false) {
            throw new RuntimeException('Could not write the MySQL options file.');
        }

        try {
            chmod($path, 0600);
            file_put_contents($path, implode("\n", $lines)."\n");
            $callback($path);
        } finally {
            @unlink($path);
        }
    }

    /**
     * @param  list<string>  $command
     * @param  resource|null  $input
     */
    private function run(array $command, $input = null): void
    {
        $result = Process::timeout(max(60, (int) config('taskora.backup.timeout', 3600)))
            ->input($input)
            ->run($command);

        if ($result->failed()) {
            throw new RuntimeException(basename($command[0]).' failed: '.Str::limit(trim($result->errorOutput() ?: $result->output()), 500));
        }
    }
}
