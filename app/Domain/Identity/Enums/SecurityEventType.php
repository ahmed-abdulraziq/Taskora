<?php

namespace App\Domain\Identity\Enums;

/**
 * What happened to an account (H10).
 */
enum SecurityEventType: string
{
    case SignedIn = 'signed_in';
    case SignInFailed = 'sign_in_failed';
    case LockedOut = 'locked_out';
    case PasswordChanged = 'password_changed';
    case PasswordReset = 'password_reset';
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorDisabled = 'two_factor_disabled';
    case TokenCreated = 'token_created';
    case TokenRevoked = 'token_revoked';
    case DeletionRequested = 'deletion_requested';
    case DeletionCanceled = 'deletion_canceled';
    case DataExported = 'data_exported';
}
