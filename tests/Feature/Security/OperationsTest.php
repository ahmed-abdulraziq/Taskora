<?php

use App\Support\Backup\Backups;
use App\Support\Backup\DatabaseDump;
use App\Support\Health\Health;
use App\Support\Health\QueueHeartbeat;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
| H15: /up checks what the app needs, heartbeats show the scheduler and the
| queue worker run, and backups of the database and the files restore.
*/

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    Storage::fake('backups');
});

afterEach(function () {
    if ($path = config('database.connections.backup_test.database')) {
        DB::purge('backup_test');
        File::delete([$path, $path.'-wal', $path.'-shm']);
    }
});

/**
 * A small SQLite database in a file, as the one backups take.
 */
function backupDatabase(): void
{
    $path = storage_path('framework/testing/backup-'.Str::random(8).'.sqlite');
    File::ensureDirectoryExists(dirname($path));
    touch($path);

    config([
        'database.connections.backup_test' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '', 'foreign_key_constraints' => true],
        'taskora.backup.connection' => 'backup_test',
    ]);

    Schema::connection('backup_test')->create('migrations', function (Blueprint $table) {
        $table->increments('id');
        $table->string('migration');
        $table->integer('batch');
    });
    Schema::connection('backup_test')->create('notes', function (Blueprint $table) {
        $table->id();
        $table->string('body');
    });

    DB::connection('backup_test')->table('migrations')->insert(['migration' => '2026_12_22_000000_create_notes_table', 'batch' => 1]);
    DB::connection('backup_test')->table('notes')->insert([['body' => 'one'], ['body' => 'two'], ['body' => 'three']]);
}

/**
 * @return array<int, string>
 */
function zipNames(string $path): array
{
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $names = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = (string) $zip->getNameIndex($i);
    }

    $zip->close();

    return $names;
}

it('answers /up while the database, cache and files disk work', function () {
    $this->get('/up')->assertOk();

    expect(app(Health::class)->check())->toBe(['database' => null, 'cache' => null, 'files' => null]);
});

it('fails /up when the scheduler or the queue worker stops, with heartbeats on', function () {
    config(['taskora.health.heartbeats' => true]);
    $this->get('/up')->assertStatus(500);

    app(Health::class)->beat('scheduler');
    dispatch(new QueueHeartbeat);
    $this->get('/up')->assertOk();

    $this->travel(6)->minutes();
    app(Health::class)->beat('scheduler');

    expect(app(Health::class)->check()['queue'])->toBe('Last heartbeat 6 minutes ago.');
    $this->get('/up')->assertStatus(500);
});

it('reports health and the newest backup on the command line', function () {
    $this->artisan('taskora:health')->expectsOutput('✓ database')->expectsOutput('✓ files')->assertSuccessful();

    config(['taskora.backup.enabled' => true]);
    $this->artisan('taskora:health')->expectsOutput('✗ backup: none yet')->assertFailed();
});

it('backs up the database and the stored files, and restores them', function () {
    backupDatabase();
    Storage::disk('local')->put('companies/1/files/1/v1/brief.pdf', 'the brief');
    Storage::disk('local')->put('exports/1/old-export.zip', 'an export');
    Storage::disk('public')->put('companies/1/logo.png', 'logo');

    $this->artisan('taskora:backup')->assertSuccessful();

    $backups = app(Backups::class)->all();
    expect($backups)->toHaveCount(1)
        ->and($backups[0]['name'])->toStartWith(Backups::PREFIX)
        ->and(zipNames(Storage::disk('backups')->path($backups[0]['name'])))
        ->toContain('manifest.json', 'database.sqlite', 'disks/files/companies/1/files/1/v1/brief.pdf', 'disks/public/companies/1/logo.png')
        ->not->toContain('disks/files/exports/1/old-export.zip');

    // Things go wrong after the backup.
    DB::connection('backup_test')->table('notes')->delete();
    DB::connection('backup_test')->table('notes')->insert(['body' => 'later']);
    Storage::disk('local')->delete('companies/1/files/1/v1/brief.pdf');
    Storage::disk('public')->delete('companies/1/logo.png');

    $this->artisan('taskora:restore', ['--force' => true, '--strict' => true])->assertSuccessful();

    expect(DB::connection('backup_test')->table('notes')->orderBy('id')->pluck('body')->all())->toBe(['one', 'two', 'three'])
        ->and(Storage::disk('local')->get('companies/1/files/1/v1/brief.pdf'))->toBe('the brief')
        ->and(Storage::disk('public')->get('companies/1/logo.png'))->toBe('logo');
});

it('encrypts a backup, file names included, and needs the password to restore it', function () {
    backupDatabase();
    config(['taskora.backup.password' => 'correct horse battery']);
    Storage::disk('local')->put('companies/1/files/1/v1/salaries.xlsx', 'numbers');

    $name = app(Backups::class)->create();

    expect(zipNames(Storage::disk('backups')->path($name)))->toBe(['backup.zip']);

    config(['taskora.backup.password' => 'wrong']);
    expect(fn () => app(Backups::class)->restore($name))->toThrow(RuntimeException::class, 'the password it was made with');

    config(['taskora.backup.password' => null]);
    expect(fn () => app(Backups::class)->restore($name))->toThrow(RuntimeException::class, 'is encrypted');

    config(['taskora.backup.password' => 'correct horse battery']);
    DB::connection('backup_test')->table('notes')->delete();

    expect(app(Backups::class)->restore($name)['differences'])->toBe([])
        ->and(DB::connection('backup_test')->table('notes')->count())->toBe(3);
});

it('keeps backups for the kept days, and always the newest', function () {
    $disk = Storage::disk('backups');
    $put = function (string $stamp, int $daysAgo) use ($disk) {
        $disk->put(Backups::PREFIX.$stamp.'.zip', 'zip');
        touch($disk->path(Backups::PREFIX.$stamp.'.zip'), now()->subDays($daysAgo)->getTimestamp());
    };
    $put('2026-11-01-013000', 50);
    $put('2026-12-01-013000', 21);
    $put('2026-12-20-013000', 2);
    $disk->put('notes.txt', 'not a backup');

    expect(app(Backups::class)->prune())->toBe(2)
        ->and($disk->files())->toEqualCanonicalizing([Backups::PREFIX.'2026-12-20-013000.zip', 'notes.txt']);

    $disk->delete(Backups::PREFIX.'2026-12-20-013000.zip');
    $put('2026-10-01-013000', 80);

    expect(app(Backups::class)->prune())->toBe(0);
});

it('gives mysqldump the MySQL password in a private file, not on the command line', function () {
    config([
        'database.connections.backup_mysql' => [
            'driver' => 'mysql', 'host' => 'db.internal', 'port' => '3307', 'database' => 'taskora',
            'username' => 'backup', 'password' => 'p"a\ss word', 'unix_socket' => '',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'options' => [],
        ],
        'taskora.backup.connection' => 'backup_mysql',
        'taskora.backup.mysqldump_options' => '--set-gtid-purged=OFF',
    ]);
    $seen = [];
    Process::fake(function (PendingProcess $process) use (&$seen) {
        $command = (array) $process->command;
        $file = Str::after((string) collect($command)->first(fn ($part) => str_starts_with($part, '--defaults-extra-file=')), '=');
        $seen = ['command' => $command, 'file' => $file, 'options' => (string) file_get_contents($file), 'mode' => fileperms($file) & 0777];

        return Process::result();
    });

    expect(app(DatabaseDump::class)->dump(sys_get_temp_dir()))->toBe('database.sql');

    expect($seen['command'][0])->toBe('mysqldump')
        ->and($seen['command'])->toContain('--single-transaction', '--set-gtid-purged=OFF', 'taskora')
        ->and(implode(' ', $seen['command']))->not->toContain('ss word')
        ->and($seen['options'])->toContain('password = "p\"a\\\\ss word"', 'user = "backup"', 'host = "db.internal"', 'port = "3307"')
        ->and($seen['mode'])->toBe(0600)
        ->and(file_exists($seen['file']))->toBeFalse();
});
