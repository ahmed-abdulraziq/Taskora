<?php

namespace App\Domain\Market\Enums;

/**
 * What proves who a freelancer is: only its number is kept.
 */
enum VerifyKind: string
{
    case FreelanceCertificate = 'freelance';
    case CommercialRegister = 'register';
}
