<?php

namespace App\Domain\Reports\Support;

/**
 * What one person's company report covers (T-511): Owners and Admins see
 * the whole company, Managers their own departments.
 */
final readonly class ReportScope
{
    /**
     * @param  bool  $company  Whether the report covers the whole company.
     * @param  list<int>|null  $userIds  The people counted; null means everyone.
     * @param  list<int>  $departmentIds  The departments shown as rows.
     * @param  list<int>|null  $projectIds  The projects shown; null means every project.
     * @param  int|null  $departmentId  The department picked in the filter, if any.
     */
    public function __construct(
        public bool $company,
        public ?array $userIds,
        public array $departmentIds,
        public ?array $projectIds,
        public ?int $departmentId = null,
    ) {}

    /**
     * Whether the report counts everyone (no filter on people).
     */
    public function everyone(): bool
    {
        return $this->userIds === null;
    }
}
