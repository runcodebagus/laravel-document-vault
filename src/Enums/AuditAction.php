<?php

declare(strict_types=1);

namespace DocumentVault\Enums;

enum AuditAction: string
{
    case Stored = 'stored';
    case Viewed = 'viewed';
    case Downloaded = 'downloaded';
    case AccessDenied = 'access_denied';
    case Revoked = 'revoked';
    case Expired = 'expired';
    case Deleted = 'deleted';
}
