<?php

declare(strict_types=1);

namespace DocumentVault\Authorization;

use DocumentVault\Contracts\DocumentAuthorizer;
use DocumentVault\Models\SecureDocument;
use Illuminate\Contracts\Auth\Access\Gate;

final class LaravelDocumentAuthorizer implements DocumentAuthorizer
{
    public function __construct(private readonly Gate $gate) {}

    public function authorizeDownload(SecureDocument $document, mixed $actor): void
    {
        $this->gate->forUser($actor)->authorize('download', $document);
    }
}
