<?php

namespace App\Domain\Meetings\Actions;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\Meetings\Models\MeetingConnection;
use App\Domain\Meetings\Support\MeetingConnections;

/**
 * Reminds each company's Owners and Admins 30 days before their Teams
 * app's secret runs out (T-305), once per secret. Saving a new secret or
 * date starts the count again.
 */
class CheckMeetingConnections
{
    public const REMIND_DAYS_BEFORE = 30;

    public function __construct(private MeetingConnections $connections, private CurrentCompany $current) {}

    public function handle(): int
    {
        $reminded = 0;

        MeetingConnection::withoutGlobalScopes()
            ->where('enabled', true)
            ->whereNull('secret_reminded_at')
            ->whereNotNull('secret_expires_on')
            ->whereDate('secret_expires_on', '<=', now()->addDays(self::REMIND_DAYS_BEFORE)->toDateString())
            ->orderBy('id')
            ->each(function (MeetingConnection $connection) use (&$reminded) {
                $company = Company::query()->find($connection->company_id);

                if (! $company) {
                    return;
                }

                $this->current->runAs($company, function () use ($connection, &$reminded) {
                    $connection->forceFill(['secret_reminded_at' => now()])->save();
                    $this->connections->notifyAdmins($connection, 'secret_expiring');
                    $reminded++;
                });
            });

        return $reminded;
    }
}
