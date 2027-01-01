<?php

namespace App\Domain\Hiring\Enums;

enum JobKind: string
{
    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case Contract = 'contract';
    case Internship = 'internship';
}
