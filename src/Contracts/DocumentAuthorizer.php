<?php

declare(strict_types=1);

namespace DocumentVault\Contracts;

use DocumentVault\Models\SecureDocument;

interface DocumentAuthorizer
{
    public function authorizeDownload(SecureDocument $document, mixed $actor): void;
}
