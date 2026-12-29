<?php

declare(strict_types=1);

namespace DocumentVault\Contracts;

use DocumentVault\Enums\AuditAction;
use DocumentVault\Enums\AuditResult;
use DocumentVault\Models\DocumentAudit;
use DocumentVault\Models\SecureDocument;

interface AuditRecorder
{
    /** @param array<string, mixed> $metadata */
    public function record(
        SecureDocument $document,
        AuditAction $action,
        AuditResult $result,
        mixed $actor = null,
        ?string $reason = null,
        array $metadata = [],
    ): DocumentAudit;
}
