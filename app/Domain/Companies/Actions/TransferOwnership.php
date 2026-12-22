<?php

namespace App\Domain\Companies\Actions;

use App\Domain\Companies\Enums\CompanyRole;
use App\Domain\Companies\Models\AuditLog;
use App\Domain\Companies\Models\Membership;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hands the company to another active member. The old Owner becomes Admin.
 */
class TransferOwnership
{
    public function handle(Membership $from, Membership $to): void
    {
        if ($from->role !== CompanyRole::Owner || $from->company_id !== $to->company_id || $from->is($to) || ! $to->isActive()) {
            throw ValidationException::withMessages(['member' => __('companies.errors.cannot_transfer')]);
        }

        DB::transaction(function () use ($from, $to) {
            $to->forceFill(['role' => CompanyRole::Owner])->save();
            $from->forceFill(['role' => CompanyRole::Admin])->save();
        });

        AuditLog::record($from->user_id, 'company.ownership_transferred', $to, [
            'from' => $from->user->name,
            'to' => $to->user->name,
            'user_id' => $to->user_id,
        ]);
    }
}
