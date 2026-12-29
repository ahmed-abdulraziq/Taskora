<?php

use App\Domain\Companies\Actions\ExportCompanyData;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Jobs\PurgeCompany;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Files\Actions\MoveCompanyFiles;
use App\Domain\Files\Actions\PurgeItem;
use App\Domain\Files\Enums\StorageProvider;
use App\Domain\Files\Models\File;
use App\Domain\Files\Models\FileVersion;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\Files\Notifications\CompanyStorageNeedsAttention;
use App\Domain\Files\Storage\CompanyStores;
use App\Domain\Files\Storage\StorageException;
use App\Domain\Files\Support\FileStorage;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;

/*
| A company's own online storage: its files go there instead of the
| platform's disk. The services themselves are played by Http::fake().
*/

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
    Sleep::fake();
    Notification::fake();
    [$this->owner, $this->company] = memberOf();
    $this->root = companyRoot($this->company);
});

/**
 * Plays an S3-like service in memory. $refuse answers every request with
 * an S3 error instead.
 */
function fakeBucket(): stdClass
{
    $bucket = new stdClass;
    $bucket->objects = [];
    $bucket->hosts = [];
    $bucket->refuse = null;

    Http::fake(function (Request $request) use ($bucket) {
        $url = parse_url($request->url());
        $bucket->hosts[] = $url['host'];

        if ($bucket->refuse) {
            [$status, $code] = $bucket->refuse;

            return Http::response("<?xml version=\"1.0\"?><Error><Code>{$code}</Code><Message>No</Message></Error>", $status);
        }

        $key = rawurldecode($url['path']);

        if ($request->method() === 'PUT') {
            $bucket->objects[$key] = $request->body();

            return Http::response('', 200, ['ETag' => '"x"']);
        }

        if ($request->method() === 'DELETE') {
            unset($bucket->objects[$key]);

            return Http::response('', 204);
        }

        return isset($bucket->objects[$key])
            ? Http::response($bucket->objects[$key])
            : Http::response('<?xml version="1.0"?><Error><Code>NoSuchKey</Code><Message>No</Message></Error>', 404);
    });

    return $bucket;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function connectStorage(Company $company, array $attributes = [], bool $active = true): StorageConnection
{
    return inCompany($company, function () use ($attributes, $active) {
        $connection = new StorageConnection([
            'provider' => StorageProvider::Wasabi,
            'credentials' => ['key' => 'KEY', 'secret' => 'SECRET'],
            'settings' => ['bucket' => 'acme-files', 'region' => 'eu-central-1', 'folder' => 'taskora/acme'],
            'account_name' => 'acme-files',
            'account_id' => 'acme-files/eu-central-1',
            ...$attributes,
        ]);
        $connection->forceFill(['active' => $active])->save();

        return $connection;
    });
}

/**
 * A drive that is signed in to, with a token good for an hour.
 *
 * @param  array<string, string>  $settings
 */
function connectDrive(Company $company, StorageProvider $provider, array $settings = [], int $expiresIn = 3600): StorageConnection
{
    return connectStorage($company, [
        'provider' => $provider,
        'credentials' => ['access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'expires_at' => now()->getTimestamp() + $expiresIn],
        'settings' => ['folder' => 'Taskora Acme', 'folder_id' => 'folder-1', ...$settings],
        'account_name' => 'boss@acme.test',
    ]);
}

function sendFile(string $name = 'brief.pdf', string $content = 'the brief')
{
    return test()->actingAs(test()->owner)->post(route('files.upload', test()->company), [
        'folder_id' => test()->root->id,
        'files' => [UploadedFile::fake()->createWithContent($name, $content)],
    ]);
}

const WASABI = ['bucket' => 'acme-files', 'region' => 'eu-central-1', 'key' => 'KEY', 'secret' => 'SECRET'];

it('shows every service, with those the platform has no app for as coming soon', function () {
    config(['taskora.storage.apps.google_drive' => ['client_id' => 'id', 'client_secret' => 'secret']]);

    $this->actingAs($this->owner)->get(route('company.storage.show', $this->company))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('companies/storage')
            ->has('providers', 10)
            ->where('platform.active', true)
            ->where('providers', fn ($providers) => collect($providers)->where('ready', false)->pluck('value')->all() === ['onedrive', 'dropbox', 'box']));

    $this->post(route('company.storage.sign-in', [$this->company, 'box']))->assertNotFound();
});

it('is for Owners and Admins only', function (CompanyRole $role, bool $allowed) {
    fakeBucket();
    $user = joinCompany(User::factory()->create(), $this->company, $role);
    $connection = connectStorage($this->company);
    $this->actingAs($user);

    $statuses = [
        $this->get(route('company.storage.show', $this->company))->status(),
        $this->post(route('company.storage.connect', [$this->company, 'wasabi']), WASABI)->status(),
        $this->post(route('company.storage.sign-in', [$this->company, 'box']))->status(),
        $this->post(route('company.storage.test', [$this->company, $connection]))->status(),
        $this->post(route('company.storage.move', $this->company))->status(),
        $this->post(route('company.storage.use', $this->company))->status(),
        $this->delete(route('company.storage.destroy', [$this->company, $connection]))->status(),
    ];

    expect($statuses)->toBe($allowed ? [200, 302, 404, 302, 302, 302, 302] : array_fill(0, 7, 403));
})->with([
    'admin' => [CompanyRole::Admin, true],
    'manager' => [CompanyRole::Manager, false],
    'member' => [CompanyRole::Member, false],
    'guest' => [CompanyRole::Guest, false],
]);

it('connects a bucket after trying it out, and never shows its key', function () {
    $bucket = fakeBucket();

    $this->actingAs($this->owner)->post(route('company.storage.connect', [$this->company, 'wasabi']), WASABI)
        ->assertSessionHasNoErrors();

    $connection = StorageConnection::withoutGlobalScopes()->sole();
    expect($connection->active)->toBeTrue()
        ->and($connection->company_id)->toBe($this->company->id)
        ->and($connection->credential('secret'))->toBe('SECRET')
        ->and(DB::table('storage_connections')->value('credentials'))->not->toContain('SECRET')
        ->and($bucket->objects)->toBe([])
        ->and(count($bucket->hosts))->toBe(3)
        ->and(AuditLog::withoutGlobalScopes()->where('company_id', $this->company->id)->pluck('action')->all())->toContain('storage.connected');

    $page = $this->get(route('company.storage.show', $this->company))->getContent();
    expect($page)->not->toContain('SECRET')->not->toContain('"KEY"');
});

it('saves nothing when the bucket refuses', function (int $status, string $code, string $reason) {
    fakeBucket()->refuse = [$status, $code];

    $this->actingAs($this->owner)->post(route('company.storage.connect', [$this->company, 'wasabi']), WASABI)
        ->assertSessionHasErrors(['connection' => __('storage.problems.'.$reason)]);

    expect(StorageConnection::withoutGlobalScopes()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    [403, 'SignatureDoesNotMatch', 'credentials'],
    [403, 'AccessDenied', 'permission'],
    [404, 'NoSuchBucket', 'place'],
    [301, 'PermanentRedirect', 'region'],
    [503, 'SlowDown', 'throttled'],
]);

it('refuses details that would change the address', function (string $provider, array $data, string $field) {
    $this->actingAs($this->owner)->post(route('company.storage.connect', [$this->company, $provider]), $data)
        ->assertSessionHasErrors($field);
})->with([
    ['wasabi', [...WASABI, 'region' => 'evil.test/x'], 'region'],
    ['backblaze', [...WASABI, 'region' => 'eu-1#.evil.test'], 'region'],
    ['r2', [...WASABI, 'account' => '169.254.169.254/'], 'account'],
    ['azure', ['bucket' => 'files', 'account' => 'evil.test', 'secret' => 'c2VjcmV0'], 'account'],
    ['s3', [...WASABI, 'bucket' => '../other'], 'bucket'],
]);

it('works out each service\'s address', function (StorageProvider $provider, array $settings, string $host) {
    $bucket = fakeBucket();
    $connection = connectStorage($this->company, ['provider' => $provider, 'settings' => ['bucket' => 'acme-files', 'folder' => 'taskora', ...$settings]]);

    app(CompanyStores::class)->check($connection);

    expect(array_unique($bucket->hosts))->toBe([$host]);
})->with([
    [StorageProvider::AmazonS3, ['region' => 'eu-central-1'], 'acme-files.s3.eu-central-1.amazonaws.com'],
    [StorageProvider::GoogleCloud, [], 'storage.googleapis.com'],
    [StorageProvider::CloudflareR2, ['account' => 'abc123'], 'abc123.r2.cloudflarestorage.com'],
    [StorageProvider::Backblaze, ['region' => 'us-west-004'], 's3.us-west-004.backblazeb2.com'],
    [StorageProvider::Wasabi, ['region' => 'eu-central-1'], 's3.eu-central-1.wasabisys.com'],
    [StorageProvider::Azure, ['account' => 'acmestorage'], 'acmestorage.blob.core.windows.net'],
]);

it('keeps new files in the company\'s storage and opens them from there', function () {
    $bucket = fakeBucket();
    $connection = connectStorage($this->company);

    sendFile('عقد العميل.pdf')->assertSessionHasNoErrors();

    $file = File::withoutGlobalScopes()->sole();
    $version = $file->versions()->sole();
    expect($version->disk)->toBe($connection->disk())
        ->and($version->path)->toStartWith('taskora/acme/عقد العميل ')->toEndWith('.pdf')
        ->and($bucket->objects)->toBe(['/acme-files/'.$version->path => 'the brief'])
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and(app(UsageLimits::class)->storageBytesUsed($this->company))->toBe(0);

    $link = app(FileStorage::class)->temporaryUrl($version, $file->name);
    $download = $this->get($link)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($download->streamedContent())->toBe('the brief')
        ->and($link)->toStartWith(url('/files/blob'));

    app(PurgeItem::class)->handle($file, $this->owner);
    expect($bucket->objects)->toBe([]);
});

it('doesn\'t count its own storage against the plan', function () {
    fakeBucket();
    $this->company->forceFill(['limit_overrides' => ['max_storage_mb' => 0]])->save();

    sendFile()->assertSessionHasErrors('file');
    connectStorage($this->company);
    sendFile()->assertSessionHasNoErrors();
});

it('fails the upload with the reason and tells the admins once', function () {
    $bucket = fakeBucket();
    $connection = connectStorage($this->company);
    $bucket->refuse = [403, 'InvalidAccessKeyId'];

    sendFile()->assertSessionHasErrors('file');
    sendFile()->assertSessionHasErrors('file');

    expect(File::withoutGlobalScopes()->withTrashed()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and($connection->refresh()->problem)->toBe('credentials');
    Notification::assertSentToTimes($this->owner, CompanyStorageNeedsAttention::class, 1);
    $mail = (new CompanyStorageNeedsAttention('Acme', 'acme', StorageProvider::Wasabi, 'credentials'))->toMail($this->owner);
    expect($mail->subject)->toContain('Wasabi')->and($mail->actionUrl)->toBe(url('acme/storage'));

    $bucket->refuse = null;
    sendFile()->assertSessionHasNoErrors();
    expect($connection->refresh()->problem)->toBeNull();
});

it('answers 503 when the storage can\'t be reached and 404 when the file is gone', function () {
    $bucket = fakeBucket();
    connectStorage($this->company);
    sendFile();
    $version = FileVersion::withoutGlobalScopes()->sole();
    $link = app(FileStorage::class)->temporaryUrl($version, 'brief.pdf');

    $bucket->refuse = [500, 'InternalError'];
    $this->get($link)->assertStatus(503);
    $bucket->refuse = null;
    $bucket->objects = [];
    $this->get($link)->assertNotFound();
});

it('moves everything over and back without losing a file', function () {
    $bucket = fakeBucket();
    sendFile('one.pdf', 'one');
    sendFile('two.pdf', 'two');
    $file = File::withoutGlobalScopes()->where('name', 'one.pdf')->sole();
    // A restored version shares the bytes of the first.
    $first = $file->versions()->sole();
    inCompany($this->company, fn () => FileVersion::create([...$first->only(['file_id', 'disk', 'path', 'size', 'mime_type']), 'number' => 2, 'copy_of_id' => $first->id]));
    $connection = connectStorage($this->company);

    $this->actingAs($this->owner)->post(route('company.storage.move', $this->company))->assertSessionHasNoErrors();

    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and(array_values($bucket->objects))->toEqualCanonicalizing(['one', 'two'])
        ->and(FileVersion::withoutGlobalScopes()->distinct()->pluck('disk')->all())->toBe([$connection->disk()])
        ->and($file->versions()->distinct()->count('path'))->toBe(1)
        ->and(MoveCompanyFiles::running($this->company->id))->toBeNull();

    // In use, then holding files: neither can be removed.
    $this->delete(route('company.storage.destroy', [$this->company, $connection]))->assertSessionHasErrors('connection');
    $this->post(route('company.storage.use', $this->company), ['connection' => null]);
    $this->delete(route('company.storage.destroy', [$this->company, $connection]))->assertSessionHasErrors('connection');

    $this->post(route('company.storage.move', $this->company))->assertSessionHasNoErrors();
    expect($bucket->objects)->toBe([])
        ->and(collect(Storage::disk('local')->allFiles())->map(fn ($p) => Storage::disk('local')->get($p))->all())->toEqualCanonicalizing(['one', 'two']);

    $this->delete(route('company.storage.destroy', [$this->company, $connection]))->assertSessionHasNoErrors();
    expect(StorageConnection::withoutGlobalScopes()->count())->toBe(0);
});

it('keeps the old copy when the move fails or a file is damaged', function () {
    $bucket = fakeBucket();
    sendFile('one.pdf', 'one');
    sendFile('two.pdf', 'two');
    connectStorage($this->company);
    $damaged = FileVersion::withoutGlobalScopes()->orderBy('id')->first();
    Storage::disk('local')->put($damaged->path, 'o');

    $this->actingAs($this->owner)->post(route('company.storage.move', $this->company));
    expect($damaged->refresh()->disk)->toBe('local')
        ->and(Storage::disk('local')->exists($damaged->path))->toBeTrue()
        ->and(array_values($bucket->objects))->toBe(['two']);

    Storage::disk('local')->put($damaged->path, 'one');
    $bucket->refuse = [403, 'AccessDenied'];
    $this->post(route('company.storage.move', $this->company));
    expect($damaged->refresh()->disk)->toBe('local')
        ->and(Storage::disk('local')->get($damaged->path))->toBe('one')
        ->and(MoveCompanyFiles::running($this->company->id))->toBeNull();
});

it('doesn\'t bring back more than the plan has room for', function () {
    fakeBucket();
    $connection = connectStorage($this->company);
    sendFile();
    $this->company->forceFill(['limit_overrides' => ['max_storage_mb' => 0]])->save();

    $this->actingAs($this->owner)->post(route('company.storage.use', $this->company), ['connection' => null]);
    $this->post(route('company.storage.move', $this->company))->assertSessionHasErrors('move');
    expect(FileVersion::withoutGlobalScopes()->sole()->disk)->toBe($connection->disk());
});

it('exports files from the company\'s storage, and leaves them there when the company is purged', function () {
    $bucket = fakeBucket();
    connectStorage($this->company);
    sendFile();

    $zip = Storage::disk('local')->path(app(ExportCompanyData::class)->handle($this->company));
    $archive = new ZipArchive;
    $archive->open($zip);
    $names = collect(range(0, $archive->numFiles - 1))->map(fn ($i) => $archive->getNameIndex($i));
    $brief = $names->first(fn ($n) => str_ends_with($n, 'brief.pdf'));
    expect($archive->getFromName($brief))->toBe('the brief')
        ->and($names->filter(fn ($n) => str_contains($n, 'storage_connections'))->all())->toBe([]);

    $this->company->delete();
    PurgeCompany::dispatchSync($this->company->id);
    expect(Company::withTrashed()->find($this->company->id))->toBeNull()
        ->and($bucket->objects)->toHaveCount(1);
});

it('never opens another company\'s storage', function () {
    fakeBucket();
    [, $other] = memberOf();
    $theirs = connectStorage($other);
    $this->actingAs($this->owner);

    $this->post(route('company.storage.use', $this->company), ['connection' => $theirs->id])->assertNotFound();
    $this->post(route('company.storage.test', [$this->company, $theirs]))->assertNotFound();
    $this->delete(route('company.storage.destroy', [$this->company, $theirs]))->assertNotFound();
    expect($theirs->refresh()->active)->toBeTrue();
});

/**
 * Starts the sign-in and returns the state it sent along.
 */
function startSignIn(string $provider, array $data = []): string
{
    config(["taskora.storage.apps.{$provider}" => ['client_id' => 'app-id', 'client_secret' => 'app-secret']]);
    $response = test()->actingAs(test()->owner)->post(route('company.storage.sign-in', [test()->company, $provider]), $data);
    parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
    expect($query['redirect_uri'])->toBe(route('company.storage.callback', $provider));

    return $query['state'];
}

it('connects Google Drive by signing in', function () {
    $content = '';
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => 3600, 'scope' => 'https://www.googleapis.com/auth/drive.file']),
        'www.googleapis.com/drive/v3/about*' => Http::response(['user' => ['emailAddress' => 'boss@acme.test', 'permissionId' => '42']]),
        'www.googleapis.com/upload/*uploadType=resumable*' => Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/drive/v3/files?upload_id=u1']),
        'www.googleapis.com/upload/*upload_id=u1' => function (Request $r) use (&$content) {
            $content = $r->body();

            return Http::response(['id' => 'file-1']);
        },
        'www.googleapis.com/drive/v3/files?fields=id' => Http::response(['id' => 'folder-9']),
        'www.googleapis.com/drive/v3/files/file-1?alt=media' => function () use (&$content) {
            return Http::response($content);
        },
        'www.googleapis.com/drive/v3/files/file-1' => Http::response('', 204),
    ]);
    $state = startSignIn('google_drive');

    $this->get(route('company.storage.callback', ['provider' => 'google_drive', 'state' => $state, 'code' => 'c']))
        ->assertRedirect(route('company.storage.show', $this->company));

    $connection = StorageConnection::withoutGlobalScopes()->sole();
    expect($connection->account_name)->toBe('boss@acme.test')
        ->and($connection->setting('folder_id'))->toBe('folder-9')
        ->and($connection->credential('refresh_token'))->toBe('r')
        ->and($connection->active)->toBeTrue();

    // The same state can't be used again.
    $this->get(route('company.storage.callback', ['provider' => 'google_drive', 'state' => $state, 'code' => 'c']))->assertForbidden();
});

it('refuses a Google sign-in without the permission, and a cancelled one', function () {
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'a', 'refresh_token' => 'r', 'scope' => 'openid'])]);

    $this->get(route('company.storage.callback', ['provider' => 'google_drive', 'state' => startSignIn('google_drive'), 'code' => 'c']))->assertRedirect();
    $this->get(route('company.storage.callback', ['provider' => 'google_drive', 'state' => startSignIn('google_drive'), 'error' => 'access_denied']))->assertRedirect();
    expect(StorageConnection::withoutGlobalScopes()->count())->toBe(0);
});

it('lets only the admin who started a sign-in finish it', function () {
    $state = startSignIn('box');
    $saved = session('storage.oauth.'.$state);
    $other = joinCompany(User::factory()->create(), $this->company, CompanyRole::Admin);

    $this->actingAs($other)->withSession(['storage.oauth.'.$state => $saved])
        ->get(route('company.storage.callback', ['provider' => 'box', 'state' => $state, 'code' => 'c']))->assertForbidden();

    $state = startSignIn('box');
    $this->company->memberships()->where('user_id', $this->owner->id)->update(['role' => CompanyRole::Member]);
    $this->get(route('company.storage.callback', ['provider' => 'box', 'state' => $state, 'code' => 'c']))->assertForbidden();
});

it('only takes a SharePoint address for a site', function () {
    config(['taskora.storage.apps.onedrive' => ['client_id' => 'i', 'client_secret' => 's']]);
    $this->actingAs($this->owner)
        ->post(route('company.storage.sign-in', [$this->company, 'onedrive']), ['site' => 'https://evil.test/sharepoint.com'])
        ->assertSessionHasErrors('site');
});

it('stores, reads and deletes in every drive', function (StorageProvider $provider, array $settings, string $upload, string $download, string $delete) {
    Http::fake([
        // Google answers first with the address to send the bytes to.
        '*uploadType=resumable*' => Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/drive/v3/files?upload_id=u1']),
        '*' => fn (Request $r) => match (true) {
            fnmatch($upload, $r->url()) => Http::response(['id' => 'id:1', 'entries' => [['id' => 'id:1']]]),
            fnmatch($download, $r->url()) && ! ($r->method() === 'DELETE') => Http::response('bytes'),
            fnmatch($delete, $r->url()) => Http::response('', 200),
            default => Http::response(['url' => $r->url()], 418),
        },
    ]);
    $store = app(CompanyStores::class)->open(connectDrive($this->company, $provider, $settings));
    $local = tempnam(sys_get_temp_dir(), 'test');
    file_put_contents($local, 'bytes');

    expect($store->put($local, 'عقد abc.pdf', 'application/pdf'))->toBe('id:1')
        ->and(stream_get_contents($store->read('id:1')))->toBe('bytes');
    $store->delete('id:1');
    unlink($local);

    Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer access-1') && str_contains($r->body(), 'bytes'));
})->with([
    'Google Drive' => [StorageProvider::GoogleDrive, [], '*upload_id=u1', '*/drive/v3/files/id%3A1?alt=media', '*/drive/v3/files/id%3A1'],
    'OneDrive' => [StorageProvider::OneDrive, ['drive_id' => 'd1'], '*/drives/d1/items/folder-1:/*.pdf:/content', '*/drives/d1/items/id%3A1/content', '*/drives/d1/items/id%3A1'],
    'Dropbox' => [StorageProvider::Dropbox, [], 'https://content.dropboxapi.com/2/files/upload', 'https://content.dropboxapi.com/2/files/download', 'https://api.dropboxapi.com/2/files/delete_v2'],
    'Box' => [StorageProvider::Box, [], 'https://upload.box.com/api/2.0/files/content', '*/2.0/files/id%3A1/content', '*/2.0/files/id%3A1'],
]);

it('says why a drive refused', function (StorageProvider $provider, int $status, array $body, string $reason) {
    Http::fake(['*' => Http::response($body, $status)]);
    $store = app(CompanyStores::class)->open(connectDrive($this->company, $provider, ['drive_id' => 'd1']));
    $local = tempnam(sys_get_temp_dir(), 'test');

    try {
        $store->put($local, 'a.pdf', 'application/pdf');
        $this->fail('It should have been refused.');
    } catch (StorageException $e) {
        expect($e->reason)->toBe($reason);
    } finally {
        unlink($local);
    }
})->with([
    [StorageProvider::GoogleDrive, 403, ['error' => ['errors' => [['reason' => 'storageQuotaExceeded']]]], 'full'],
    [StorageProvider::GoogleDrive, 401, [], 'credentials'],
    [StorageProvider::OneDrive, 507, [], 'full'],
    [StorageProvider::OneDrive, 403, [], 'permission'],
    [StorageProvider::Dropbox, 409, ['error_summary' => 'path/insufficient_space/..'], 'full'],
    [StorageProvider::Dropbox, 429, [], 'throttled'],
    [StorageProvider::Box, 403, ['code' => 'storage_limit_exceeded'], 'full'],
    [StorageProvider::Box, 413, [], 'too_big'],
]);

it('renews a token that ran out, and keeps the new refresh token', function () {
    config(['taskora.storage.apps.box' => ['client_id' => 'i', 'client_secret' => 's']]);
    Http::fake([
        'api.box.com/oauth2/token' => Http::sequence()->push(['access_token' => 'access-2', 'refresh_token' => 'refresh-2', 'expires_in' => 3600]),
        'api.box.com/2.0/files/*' => Http::response('bytes'),
    ]);
    $connection = connectDrive($this->company, StorageProvider::Box, expiresIn: 5);
    // Opened before the other renewed it: Box takes a refresh token once.
    $stale = StorageConnection::withoutGlobalScopes()->find($connection->id);

    app(CompanyStores::class)->open($connection)->read('1');
    app(CompanyStores::class)->open($stale)->read('1');

    expect($connection->refresh()->credential('refresh_token'))->toBe('refresh-2');
    Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer access-2'));
});

it('marks the connection when the sign-in was taken back', function () {
    Http::fake(['api.box.com/oauth2/token' => Http::response(['error' => 'invalid_grant'], 400)]);
    $connection = connectDrive($this->company, StorageProvider::Box, expiresIn: 5);

    sendFile()->assertSessionHasErrors('file');
    expect($connection->refresh()->problem)->toBe('credentials');
});

it('makes its folder again when someone deleted it', function () {
    Http::fake([
        'upload.box.com/*' => fn (Request $r) => str_contains($r->body(), 'folder-1')
            ? Http::response(['code' => 'not_found'], 404)
            : Http::response(['entries' => [['id' => '7']]], 201),
        'api.box.com/2.0/folders' => Http::sequence()
            ->push(['type' => 'error', 'code' => 'item_name_in_use'], 409)
            ->push(['type' => 'folder', 'id' => 'folder-2'], 201),
    ]);
    $connection = connectDrive($this->company, StorageProvider::Box);

    sendFile()->assertSessionHasNoErrors();
    expect($connection->refresh()->setting('folder_id'))->toBe('folder-2')
        ->and(FileVersion::withoutGlobalScopes()->sole()->path)->toBe('7');
});

it('treats a storage that can\'t be reached as temporary', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));
    $connection = connectDrive($this->company, StorageProvider::Dropbox);

    sendFile()->assertSessionHasErrors('file');
    expect($connection->refresh()->problem)->toBeNull();
    Notification::assertNothingSent();
});
