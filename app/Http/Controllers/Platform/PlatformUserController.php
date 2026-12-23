<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Platform\Actions\ModerateAccounts;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Everyone on the platform, for its admins (T-605): find someone, and
 * suspend an account that abuses the service.
 */
class PlatformUserController extends Controller
{
    private const STATUSES = ['all', 'active', 'suspended', 'leaving', 'admins'];

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : 'all';

        $page = User::query()
            ->whereNull('anonymized_at')
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('email', 'like', '%'.$q.'%')))
            ->when($status === 'active', fn (Builder $query) => $query->whereNull('suspended_at')->whereNull('deletes_at'))
            ->when($status === 'suspended', fn (Builder $query) => $query->whereNotNull('suspended_at'))
            ->when($status === 'leaving', fn (Builder $query) => $query->whereNotNull('deletes_at'))
            ->when($status === 'admins', fn (Builder $query) => $query->whereNotNull('super_admin_at'))
            ->withCount('memberships')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('platform/users', [
            'users' => collect($page->items())->map(fn (User $user) => [
                ...$user->only(['id', 'name', 'email', 'suspension_reason']),
                'companies' => (int) $user->getAttribute('memberships_count'),
                'two_factor' => $user->two_factor_confirmed_at !== null,
                'super_admin' => $user->isSuperAdmin(),
                'status' => $user->suspended_at ? 'suspended' : ($user->deletes_at ? 'leaving' : 'active'),
                'created_at' => $user->created_at?->toIso8601String(),
                'last_active_at' => $user->last_active_at?->toIso8601String(),
            ])->values(),
            'filters' => ['q' => $q, 'status' => $status],
            'pagination' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function suspend(Request $request, int $platformUser, ModerateAccounts $moderate): RedirectResponse
    {
        $user = User::query()->whereNull('anonymized_at')->findOrFail($platformUser);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $moderate->suspendUser($user, $request->user(), $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('platform.user_suspended', ['name' => $user->name])]);

        return back();
    }

    public function restore(Request $request, int $platformUser, ModerateAccounts $moderate): RedirectResponse
    {
        $user = User::query()->whereNull('anonymized_at')->findOrFail($platformUser);

        $moderate->restoreUser($user, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('platform.user_restored', ['name' => $user->name])]);

        return back();
    }
}
