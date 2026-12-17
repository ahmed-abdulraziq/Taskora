<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\Actions\InviteMember;
use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\Department;
use App\Domain\Companies\Support\CurrentCompany;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MembershipResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MemberController extends Controller
{
    public function __construct(private CurrentCompany $current) {}

    public function index(): AnonymousResourceCollection
    {
        $company = $this->current->get();
        Gate::authorize('viewMembers', $company);

        return MembershipResource::collection(
            $company->memberships()->with(['user', 'department'])->orderBy('id')->cursorPaginate(50),
        );
    }

    public function invite(Request $request, InviteMember $invite): JsonResponse
    {
        $company = $this->current->get();
        Gate::authorize('inviteMembers', $company);

        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(CompanyRole::class)],
            'department_id' => ['nullable', 'integer'],
            'job_title' => ['nullable', 'string', 'max:100'],
        ]);

        $invitation = $invite->handle($company, $this->current->membership(), [
            'email' => (string) $data['email'],
            'role' => CompanyRole::from((string) $data['role']),
            'department_id' => isset($data['department_id']) ? (int) $data['department_id'] : null,
            'job_title' => isset($data['job_title']) ? (string) $data['job_title'] : null,
        ]);

        return response()->json([
            'data' => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ],
        ], 201);
    }

    public function departments(): JsonResponse
    {
        Gate::authorize('viewMembers', $this->current->get());

        return response()->json([
            'data' => Department::query()->orderBy('name')->get(['id', 'name', 'parent_id', 'head_user_id']),
        ]);
    }
}
