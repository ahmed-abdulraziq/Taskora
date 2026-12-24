<?php

namespace App\Http\Controllers\Companies;

use App\Domain\Companies\Actions\AcceptInvitation;
use App\Domain\Companies\Actions\ImportInvitations;
use App\Domain\Companies\Actions\InviteMember;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Invitation;
use App\Domain\Companies\Support\CurrentCompany;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function store(Request $request, Company $company, InviteMember $invite, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('inviteMembers', $company);

        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(CompanyRole::class)],
            'department_id' => ['nullable', 'integer'],
            'job_title' => ['nullable', 'string', 'max:100'],
        ]);

        $invite->handle($company, $current->membership(), [
            'email' => (string) $data['email'],
            'role' => CompanyRole::from((string) $data['role']),
            'department_id' => isset($data['department_id']) ? (int) $data['department_id'] : null,
            'job_title' => isset($data['job_title']) ? (string) $data['job_title'] : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('companies.invitation_sent', ['email' => $data['email']])]);

        return back();
    }

    /**
     * Checks an Excel file or a CSV and flashes its rows, each with what's wrong, if anything.
     */
    public function preview(Request $request, Company $company, ImportInvitations $import, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('inviteMembers', $company);

        $request->validate(['file' => ['required', 'file', 'max:1024', 'extensions:xlsx,csv,txt']]);

        $rows = $import->read($request->file('file'));

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('companies.import.empty')]);
        }

        Inertia::flash('importPreview', $import->check($company, $current->membership() ?? abort(403), $rows));

        return back();
    }

    /**
     * Sends the rows that pass the check again.
     */
    public function import(Request $request, Company $company, ImportInvitations $import, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('inviteMembers', $company);

        $data = $request->validate([
            'rows' => ['required', 'array', 'max:'.ImportInvitations::MAX_ROWS],
            'rows.*.email' => ['nullable', 'string', 'max:255'],
            'rows.*.name' => ['nullable', 'string', 'max:255'],
            'rows.*.department' => ['nullable', 'string', 'max:255'],
            'rows.*.role' => ['nullable', 'string', 'max:50'],
        ]);

        /** @var list<array{email?: mixed, name?: mixed, department?: mixed, role?: mixed}> $rows */
        $rows = array_values($data['rows']);
        $result = $import->send($company, $current->membership() ?? abort(403), $rows);

        Inertia::flash('toast', ['type' => 'success', 'message' => __($result['skipped'] > 0 ? 'companies.import.sent_skipped' : 'companies.import.sent', $result)]);

        return back();
    }

    public function destroy(Company $company, Invitation $invitation, CurrentCompany $current): RedirectResponse
    {
        Gate::authorize('inviteMembers', $company);

        if (! $current->membership()?->role->canAssign($invitation->role)) {
            throw ValidationException::withMessages(['invitation' => __('companies.errors.role_not_allowed')]);
        }

        $invitation->delete();

        return back();
    }

    /**
     * The page the invitation email links to. Open to guests, who are asked
     * to sign in or sign up with the invited email first.
     */
    public function show(Request $request, string $token): Response
    {
        $invitation = Invitation::findByToken($token);
        $user = $request->user();

        if (! $user) {
            // Bring them back here after signing in or verifying their email.
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return Inertia::render('invitations/show', [
            'token' => $token,
            'invitation' => $invitation ? [
                'email' => $invitation->email,
                'role' => $invitation->role->value,
                'company' => $invitation->company->only(['name', 'logo_url']),
                'inviter' => $invitation->inviter?->name,
                'status' => $invitation->isPending() ? 'pending' : ($invitation->isExpired() ? 'expired' : 'accepted'),
                'emailMatches' => $user ? strcasecmp($user->email, $invitation->email) === 0 : null,
            ] : null,
        ]);
    }

    public function accept(Request $request, string $token, AcceptInvitation $accept): RedirectResponse
    {
        $invitation = Invitation::findByToken($token);

        abort_if(! $invitation, 404);

        $membership = $accept->handle($invitation, $request->user());

        return redirect()->route('company.dashboard', $membership->company);
    }

    /**
     * Accept from the onboarding page, where pending invitations for the
     * user's email are listed by id (the user never saw the token).
     */
    public function acceptPending(Request $request, int $invitation, AcceptInvitation $accept): RedirectResponse
    {
        $model = Invitation::withoutGlobalScopes()
            ->where('email', $request->user()->email)
            ->findOrFail($invitation);

        $membership = $accept->handle($model, $request->user());

        return redirect()->route('company.dashboard', $membership->company);
    }
}
