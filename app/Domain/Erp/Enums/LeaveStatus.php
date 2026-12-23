<?php

namespace App\Domain\Erp\Enums;

enum LeaveStatus: string
{
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
}
