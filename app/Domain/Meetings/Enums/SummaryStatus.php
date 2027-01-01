<?php

namespace App\Domain\Meetings\Enums;

enum SummaryStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
    /** Used in the minutes, or thrown away. */
    case Closed = 'closed';
}
