<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\Membership;
use App\Domain\Companies\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or edits a team and sets its members. Members and the lead must
 * be active members of the company; the lead is always in the team.
 */
class SaveTeam
{
    /**
     * @param  array{name: string, description?: string|null, color?: string|null, lead_user_id?: int|null, member_ids?: list<int>|null}  $data
     */
    public function handle(Company $company, array $data, ?Team $team = null): Team
    {
        $leadId = isset($data['lead_user_id']) ? (int) $data['lead_user_id'] : null;
        $memberIds = array_map('intval', $data['member_ids'] ?? []);

        if ($leadId) {
            $memberIds[] = $leadId;
        }

        $memberIds = array_values(array_unique($memberIds));
        $known = Membership::query()
            ->where('company_id', $company->id)
            ->where('status', 'active')
            ->whereIn('user_id', $memberIds)
            ->count();

        if ($known !== count($memberIds)) {
            throw ValidationException::withMessages(['member_ids' => __('companies.errors.unknown_member')]);
        }

        return DB::transaction(function () use ($company, $data, $team, $leadId, $memberIds) {
            $team ??= new Team(['company_id' => $company->id]);
            $team->fill([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'color' => $data['color'] ?? 'blue',
                'lead_user_id' => $leadId,
            ])->save();

            $team->users()->sync($memberIds);

            return $team;
        });
    }
}
