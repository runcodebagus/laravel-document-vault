<?php

declare(strict_types=1);

namespace DocumentVault\Enums;

enum AuditResult: string
{
    case Success = 'success';
    case Denied = 'denied';
    case Failure = 'failure';
}
