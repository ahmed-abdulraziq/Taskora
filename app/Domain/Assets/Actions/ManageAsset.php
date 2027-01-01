<?php

namespace App\Domain\Assets\Actions;

use App\Domain\Assets\Models\AssetCustody;
use App\Domain\Assets\Models\CompanyAsset;
use App\Domain\Assets\Notifications\AssetHandedOver;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\Staff;
use App\Domain\TimeTracking\Support\CompanyCalendar;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What the company owns: written down, given to someone, taken back, and
 * put away when it's sold, lost or broken. One person has it at a time.
 */
class ManageAsset
{
    public function __construct(private Staff $staff, private CompanyCalendar $calendar) {}

    /**
     * @param  array<string, mixed>  $data  validated by AssetRules::asset()
     */
    public function create(Company $company, array $data): CompanyAsset
    {
        return CompanyAsset::query()->create([...$data, 'company_id' => $company->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CompanyAsset $asset, array $data): CompanyAsset
    {
        $asset->fill($data)->save();

        return $asset;
    }

    /**
     * For one written down by mistake. Once someone has had it, its
     * history stays.
     */
    public function delete(CompanyAsset $asset): void
    {
        if ($asset->custodies()->exists()) {
            throw ValidationException::withMessages(['asset' => __('assets.errors.has_history')]);
        }

        $asset->delete();
    }

    public function retire(CompanyAsset $asset, bool $retired): CompanyAsset
    {
        if ($retired && $asset->current()->exists()) {
            throw ValidationException::withMessages(['asset' => __('assets.errors.held')]);
        }

        $asset->fill(['retired_at' => $retired ? ($asset->retired_at ?? now()) : null])->save();

        return $asset;
    }

    /**
     * @param  array<string, mixed>  $data  validated by AssetRules::give()
     */
    public function give(Company $company, CompanyAsset $asset, User $actor, array $data): CompanyAsset
    {
        $member = $this->staff->members()->firstWhere('user_id', (int) $data['user_id'])
            ?? throw ValidationException::withMessages(['user_id' => __('assets.errors.person')]);
        $this->notLater($data['given_on'], 'given_on');

        DB::transaction(function () use ($asset, $actor, $member, $data) {
            // Two people can't be given it at once.
            $fresh = CompanyAsset::query()->lockForUpdate()->findOrFail($asset->id);

            if ($fresh->retired_at || $fresh->current()->exists()) {
                throw ValidationException::withMessages(['user_id' => __($fresh->retired_at ? 'assets.errors.retired' : 'assets.errors.held')]);
            }

            $fresh->custodies()->create([
                'company_id' => $fresh->company_id,
                'user_id' => $member->user_id,
                'person_name' => $member->user->name,
                'given_on' => $data['given_on'],
                'due_on' => $data['due_on'] ?? null,
                'given_note' => $data['note'] ?? null,
            ]);
            AuditLog::record($actor, 'asset.given', $fresh, ['asset' => $fresh->name, 'member' => $member->user->name]);
        });

        if ($member->user_id !== $actor->id) {
            $member->user->notify((new AssetHandedOver($asset->name, $data['due_on'] ?? null, $company->name, $company->slug))->locale($member->user->locale ?? $company->locale));
        }

        return $asset->refresh();
    }

    /**
     * A new day to give it back, or none.
     */
    public function setDue(CompanyAsset $asset, ?string $due): CompanyAsset
    {
        $custody = $this->held($asset);

        if ($due !== null && $due < $custody->given_on->toDateString()) {
            throw ValidationException::withMessages(['due_on' => __('assets.errors.due')]);
        }

        $custody->fill(['due_on' => $due, 'reminded_at' => null])->save();

        return $asset->refresh();
    }

    /**
     * @param  array<string, mixed>  $data  validated by AssetRules::takeBack()
     */
    public function takeBack(CompanyAsset $asset, User $actor, array $data): CompanyAsset
    {
        DB::transaction(function () use ($asset, $actor, $data) {
            CompanyAsset::query()->lockForUpdate()->findOrFail($asset->id);
            $custody = $this->held($asset);
            $this->notLater($data['returned_on'], 'returned_on');

            if ($data['returned_on'] < $custody->given_on->toDateString()) {
                throw ValidationException::withMessages(['returned_on' => __('assets.errors.returned')]);
            }

            $custody->fill(['returned_on' => $data['returned_on'], 'returned_note' => $data['note'] ?? null])->save();
            AuditLog::record($actor, 'asset.returned', $asset, ['asset' => $asset->name, 'member' => $custody->person_name]);
        });

        return $asset->refresh();
    }

    /**
     * Its person says they got it.
     */
    public function confirm(CompanyAsset $asset): CompanyAsset
    {
        $custody = $this->held($asset);
        $custody->fill(['confirmed_at' => $custody->confirmed_at ?? now()])->save();

        return $asset->refresh();
    }

    private function held(CompanyAsset $asset): AssetCustody
    {
        return $asset->current()->first() ?? throw ValidationException::withMessages(['asset' => __('assets.errors.not_held')]);
    }

    private function notLater(string $day, string $field): void
    {
        if ($day > $this->calendar->today()->toDateString()) {
            throw ValidationException::withMessages([$field => __('assets.errors.future')]);
        }
    }
}
