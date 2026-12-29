<?php

declare(strict_types=1);

namespace DocumentVault\Enums;

enum DocumentStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Revoked = 'revoked';
    case Deleted = 'deleted';
}
