<?php

declare(strict_types=1);

namespace DocumentVault;

use DateTimeInterface;
use DocumentVault\Models\SecureDocument;
use DocumentVault\Services\DocumentDownloader;
use DocumentVault\Services\DocumentLifecycle;
use DocumentVault\Services\DocumentUploader;
use Illuminate\Database\Eloquent\Model;

/**
 * Stable application-facing API for the package.
 */
final class DocumentVault
{
    public function __construct(
        private readonly DocumentUploader $uploader,
        private readonly DocumentDownloader $downloader,
        private readonly DocumentLifecycle $lifecycle,
    ) {}

    public function store(
        string $plaintext,
        string $type,
        string $disk,
        ?string $tenantId = null,
        ?Model $owner = null,
        ?string $mimeType = null,
        ?DateTimeInterface $expiresAt = null,
        ?Model $actor = null,
    ): SecureDocument {
        return $this->uploader->store(
            $plaintext,
            $type,
            $disk,
            $tenantId,
            $owner,
            $mimeType,
            $expiresAt,
            $actor,
        );
    }

    public function download(SecureDocument $document, mixed $actor): string
    {
        return $this->downloader->download($document, $actor);
    }

    public function revoke(SecureDocument $document, mixed $actor = null, ?string $reason = null): SecureDocument
    {
        return $this->lifecycle->revoke($document, $actor, $reason);
    }

    public function expireDue(?DateTimeInterface $at = null): int
    {
        return $this->lifecycle->expireDue($at);
    }

    public function delete(SecureDocument $document, mixed $actor = null, ?string $reason = null): void
    {
        $this->lifecycle->delete($document, $actor, $reason);
    }

    public function cleanOrphans(string $disk): int
    {
        return $this->lifecycle->cleanOrphans($disk);
    }
}
