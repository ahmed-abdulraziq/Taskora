<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Enums\CompanyPermission;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Companies\Support\UsageLimits;
use App\Domain\Files\Actions\ManageCompanyStorage;
use App\Domain\Files\Actions\MoveCompanyFiles;
use App\Domain\Files\Enums\StorageProvider;
use App\Domain\Files\Models\StorageConnection;
use App\Domain\Files\Storage\SignInApps;
use App\Domain\Files\Storage\StorageException;
use App\Domain\Files\Support\CompanyFiles;
use App\Domain\Files\Support\FileStorage;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Settings → Storage: where the company's files are kept, for Owners and
 * Admins. Keys and tokens go in and never come back out.
 */
class CompanyStorageController extends Controller
{
    /** How long signing in may take. */
    private const STATE_MINUTES = 15;

    /** The address is built from these, so only what belongs in a host or a bucket name. */
    private const RULES = [
        'bucket' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9._-]+[a-z0-9]$/'],
        'region' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9]+(-[a-z0-9]+)+$/'],
        'account' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9]+$/'],
        'key' => ['required', 'string', 'max:200', 'regex:/^[\x21-\x7E]+$/'],
        'secret' => ['required', 'string', 'max:500', 'regex:/^[\x21-\x7E]+$/'],
    ];

    public function show(Company $company, SignInApps $apps, CompanyFiles $files, FileStorage $storage, UsageLimits $limits): Response
    {
        Gate::authorize('update', $company);

        $disks = $files->byDisk($company->id);
        $connections = StorageConnection::query()->orderBy('id')->get();
        $active = $connections->firstWhere('active', true);
        $here = $active ? $active->disk() : $storage->diskName();
        $platform = ['files' => 0, 'bytes' => 0];

        foreach ($disks as $disk => $use) {
            if (! StorageConnection::isCompanyDisk((string) $disk)) {
                $platform = ['files' => $platform['files'] + $use['files'], 'bytes' => $platform['bytes'] + $use['bytes']];
            }
        }

        return Inertia::render('companies/storage', [
            'connections' => $connections->map(fn (StorageConnection $c) => [
                'id' => $c->id,
                'provider' => $c->provider->value,
                'label' => $c->provider->label(),
                'account' => $c->account_name,
                'active' => $c->active,
                'problem' => $c->problem,
                'checked_at' => $c->checked_at?->toIso8601String(),
                ...($disks[$c->disk()] ?? ['files' => 0, 'bytes' => 0]),
            ])->values(),
            'platform' => [...$platform, 'active' => $active === null, 'limit_mb' => $limits->limitsFor($company)['max_storage_mb']],
            'elsewhere' => array_sum(array_map(fn (array $use) => $use['files'], array_diff_key($disks, [$here => true]))),
            'moving' => MoveCompanyFiles::running($company->id) !== null,
            'providers' => array_map(fn (StorageProvider $p) => [
                'value' => $p->value,
                'label' => $p->label(),
                'signs_in' => $p->signsIn(),
                'ready' => $apps->ready($p),
                'fields' => $p->fields(),
            ], StorageProvider::cases()),
        ]);
    }

    /**
     * Connects storage that works with a key.
     */
    public function store(Request $request, Company $company, string $provider, ManageCompanyStorage $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $provider = StorageProvider::from($provider);
        /** @var array<string, string|null> $data */
        $data = $request->validate(
            array_intersect_key(self::RULES, array_flip($provider->fields())),
            attributes: (array) __('storage.fields'),
        );

        if ($provider === StorageProvider::Azure && base64_decode((string) $data['secret'], true) === false) {
            throw ValidationException::withMessages(['secret' => __('storage.problems.credentials')]);
        }

        try {
            $manage->connectWithKey($company, $request->user(), $provider, $data);
        } catch (StorageException $e) {
            throw ValidationException::withMessages(['connection' => __('storage.problems.'.$e->reason)]);
        }

        $this->toast('success', __('storage.connected', ['service' => $provider->label()]));

        return back();
    }

    /**
     * Sends the admin to sign in to the drive.
     */
    public function signIn(Request $request, Company $company, string $provider, SignInApps $apps): SymfonyResponse
    {
        Gate::authorize('update', $company);

        $provider = StorageProvider::from($provider);
        abort_unless($apps->ready($provider), 404);
        $data = $request->validate([
            // A SharePoint site, only ever looked up through Microsoft Graph.
            'site' => ['nullable', 'string', 'max:300', 'regex:#^https://[a-z0-9-]+\.sharepoint\.com(/[^?\#]*)?$#i'],
        ], ['site.regex' => __('storage.errors.site')]);
        $site = $provider === StorageProvider::OneDrive ? rtrim((string) ($data['site'] ?? ''), '/') : '';
        $state = Str::random(48);

        $request->session()->put('storage.oauth.'.$state, [
            'company_id' => $company->id,
            'provider' => $provider->value,
            'user_id' => $request->user()->id,
            'site' => $site,
            'expires_at' => now()->addMinutes(self::STATE_MINUTES)->getTimestamp(),
        ]);

        return Inertia::location($apps->authorizationUrl($provider, $state, $this->redirectUri($provider), $site !== ''));
    }

    /**
     * Where the sign-in comes back: one address for every company. The
     * state says which, and only the admin who started it can finish it.
     */
    public function callback(Request $request, string $provider, CurrentCompany $current, ManageCompanyStorage $manage): RedirectResponse
    {
        $provider = StorageProvider::from($provider);
        $state = (string) $request->query('state', '');
        $saved = preg_match('/^[A-Za-z0-9]{48}$/', $state) === 1 ? $request->session()->pull('storage.oauth.'.$state) : null;

        if (! is_array($saved) || $saved['provider'] !== $provider->value || $saved['user_id'] !== $request->user()->id || $saved['expires_at'] < now()->getTimestamp()) {
            abort(403);
        }

        $company = Company::query()->whereKey((int) $saved['company_id'])->first() ?? abort(404);
        $membership = $company->activeMembershipFor($request->user());

        if (! $membership || ! $membership->can(CompanyPermission::UpdateCompany)) {
            abort(403);
        }

        $current->set($company, $membership);
        $back = to_route('company.storage.show', $company);

        if ($request->filled('error') || ! $request->filled('code')) {
            $this->toast('error', __('storage.errors.cancelled'));

            return $back;
        }

        try {
            $manage->connectWithSignIn($company, $request->user(), $provider, (string) $request->query('code'), $this->redirectUri($provider), (string) $saved['site']);
            $this->toast('success', __('storage.connected', ['service' => $provider->label()]));
        } catch (StorageException $e) {
            report($e);
            $this->toast('error', __('storage.problems.'.$e->reason));
        }

        return $back;
    }

    public function test(Company $company, StorageConnection $storageConnection, ManageCompanyStorage $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        try {
            $manage->test($storageConnection);
            $this->toast('success', __('storage.works'));
        } catch (StorageException $e) {
            $this->toast('error', __('storage.problems.'.$e->reason));
        }

        return back();
    }

    /**
     * Picks where new files go: one of the company's connections, or the
     * platform when none is given.
     */
    public function use(Request $request, Company $company, ManageCompanyStorage $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $data = $request->validate(['connection' => ['nullable', 'integer']]);
        $connection = isset($data['connection']) ? StorageConnection::query()->findOrFail((int) $data['connection']) : null;
        $manage->use($company, $request->user(), $connection);
        $this->toast('success', __('storage.used', ['service' => $connection ? $connection->provider->label() : config('app.name')]));

        return back();
    }

    public function move(Request $request, Company $company, MoveCompanyFiles $move): RedirectResponse
    {
        Gate::authorize('update', $company);

        $move->start($company, $request->user());
        $this->toast('success', __('storage.move_started'));

        return back();
    }

    public function destroy(Request $request, Company $company, StorageConnection $storageConnection, ManageCompanyStorage $manage): RedirectResponse
    {
        Gate::authorize('update', $company);

        $manage->remove($storageConnection, $request->user());
        $this->toast('success', __('storage.removed'));

        return back();
    }

    private function redirectUri(StorageProvider $provider): string
    {
        return route('company.storage.callback', ['provider' => $provider->value]);
    }

    private function toast(string $type, string $message): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }
}
