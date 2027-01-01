<?php

namespace App\Domain\Market\Enums;

enum Specialty: string
{
    case Development = 'development';
    case Design = 'design';
    case Writing = 'writing';
    case Marketing = 'marketing';
    case Media = 'media';
    case Engineering = 'engineering';
    case Business = 'business';
    case Support = 'support';
    case Training = 'training';
    case Other = 'other';
}
