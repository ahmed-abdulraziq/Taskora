<?php

use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Support\FileStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    [$this->owner, $this->company] = memberOf();
    $this->root = companyRoot($this->company);
});

/**
 * Starts the stand-in for clamd and points the app at it.
 *
 * @return resource the process, to stop at the end
 */
function fakeClamd()
{
    $process = proc_open([PHP_BINARY, base_path('tests/Fixtures/fake-clamd.php')], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $port = (int) trim((string) fgets($pipes[1]));
    expect($port)->toBeGreaterThan(0);
    config(['taskora.files.clamav' => 'tcp://127.0.0.1:'.$port, 'taskora.files.clamav_timeout' => 5]);

    return $process;
}

function storedBlobs(): int
{
    return count(Storage::disk('local')->allFiles('companies'));
}

it('refuses a file over the plan limit before storing any of the upload', function () {
    $this->company->forceFill(['limit_overrides' => ['max_file_size_mb' => 1]])->save();

    $this->actingAs($this->owner)->post(route('files.upload', $this->company), [
        'folder_id' => $this->root->id,
        'files' => [UploadedFile::fake()->createWithContent('notes.txt', 'small'), UploadedFile::fake()->create('big.zip', 1500)],
    ])->assertSessionHasErrors(['files' => __('files.errors.file_too_big', ['name' => 'big.zip', 'limit' => 1])]);

    expect(File::withoutGlobalScopes()->count())->toBe(0)
        ->and(storedBlobs())->toBe(0);
});

it('checks the storage left again while saving, so uploads at the same time cannot overfill it', function () {
    $this->company->forceFill(['limit_overrides' => ['max_storage_mb' => 2]])->save();
    $first = upload($this->root, $this->owner, 'a.bin', str_repeat('a', 1000 * 1024));

    // Another upload finishes after this one was checked, before it's saved.
    app()->instance(FileStorage::class, new class($first) extends FileStorage
    {
        public function __construct(private File $other) {}

        public function put(File $file, UploadedFile $upload): array
        {
            FileVersion::query()->create([
                'company_id' => $this->other->company_id,
                'file_id' => $this->other->id,
                'number' => 2,
                'disk' => 'local',
                'path' => 'companies/elsewhere.bin',
                'size' => 1000 * 1024,
                'uploaded_by' => $this->other->uploaded_by,
            ]);

            return parent::put($file, $upload);
        }
    });

    $this->actingAs($this->owner)->post(route('files.upload', $this->company), [
        'folder_id' => $this->root->id,
        'files' => [UploadedFile::fake()->createWithContent('c.bin', str_repeat('c', 200 * 1024))],
    ])->assertSessionHasErrors(['file' => __('files.errors.storage_full', ['limit' => 2])]);

    expect(File::withoutGlobalScopes()->pluck('name')->all())->toBe(['a.bin'])
        ->and(storedBlobs())->toBe(1);
});

it('scans uploads with ClamAV and refuses one with a virus', function () {
    $clamd = fakeClamd();

    try {
        $this->actingAs($this->owner)->post(route('files.upload', $this->company), [
            'folder_id' => $this->root->id,
            'files' => [UploadedFile::fake()->createWithContent('clean.txt', str_repeat('fine ', 30000))],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->owner)->post(route('files.upload', $this->company), [
            'folder_id' => $this->root->id,
            'files' => [UploadedFile::fake()->createWithContent('bad.txt', 'hello TASKORA-TEST-VIRUS')],
        ])->assertSessionHasErrors(['file' => __('files.errors.infected', ['name' => 'bad.txt'])]);
    } finally {
        proc_terminate($clamd);
    }

    expect(File::withoutGlobalScopes()->pluck('name')->all())->toBe(['clean.txt'])
        ->and(storedBlobs())->toBe(1);
});

it('refuses uploads while ClamAV cannot be reached', function () {
    config(['taskora.files.clamav' => 'tcp://127.0.0.1:1', 'taskora.files.clamav_timeout' => 2]);

    $this->actingAs($this->owner)->post(route('files.upload', $this->company), [
        'folder_id' => $this->root->id,
        'files' => [UploadedFile::fake()->createWithContent('notes.txt', 'hello')],
    ])->assertSessionHasErrors(['file' => __('files.errors.scan_failed')]);

    expect(File::withoutGlobalScopes()->count())->toBe(0);
});
