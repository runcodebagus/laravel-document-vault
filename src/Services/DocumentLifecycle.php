<?php

declare(strict_types=1);

namespace DocumentVault\Services;

use DateTimeInterface;
use DocumentVault\Contracts\AuditRecorder;
use DocumentVault\Enums\AuditAction;
use DocumentVault\Enums\AuditResult;
use DocumentVault\Enums\DocumentStatus;
use DocumentVault\Models\SecureDocument;
use DocumentVault\Storage\DocumentStorage;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

final class DocumentLifecycle
{
    public function __construct(
        private readonly DocumentStorage $storage,
        private readonly AuditRecorder $audit,
    ) {}

    public function revoke(SecureDocument $document, mixed $actor = null, ?string $reason = null): SecureDocument
    {
        if ($document->status === DocumentStatus::Deleted) {
            return $document;
        }

        if ($document->status !== DocumentStatus::Revoked) {
            $document->status = DocumentStatus::Revoked;
            $document->save();
            $this->audit->record($document, AuditAction::Revoked, AuditResult::Success, $actor, $reason);
        }

        return $document;
    }

    public function expireDue(?DateTimeInterface $at = null): int
    {
        $at ??= now();
        /** @var Collection<int, SecureDocument> $expired */
        $expired = SecureDocument::query()
            ->where('status', DocumentStatus::Active->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $at)
            ->get();

        foreach ($expired as $document) {
            $document->status = DocumentStatus::Expired;
            $document->save();
            $this->audit->record($document, AuditAction::Expired, AuditResult::Success);
        }

        return $expired->count();
    }

    public function delete(SecureDocument $document, mixed $actor = null, ?string $reason = null): void
    {
        if ($document->status !== DocumentStatus::Deleted) {
            // Disable reads first. Physical deletion can be retried safely afterwards.
            $document->status = DocumentStatus::Deleted;
            $document->save();
            $document->delete();
        }

        try {
            $this->storage->delete($document->disk, $document->object_key);
        } catch (Throwable $exception) {
            $this->audit->record(
                $document,
                AuditAction::Deleted,
                AuditResult::Failure,
                $actor,
                'storage_delete_failed',
            );

            throw $exception;
        }

        $this->audit->record($document, AuditAction::Deleted, AuditResult::Success, $actor, $reason);
    }

    public function cleanOrphans(string $disk): int
    {
        $knownKeys = SecureDocument::query()
            ->where('disk', $disk)
            ->where('status', '!=', DocumentStatus::Deleted->value)
            ->pluck('object_key')
            ->all();
        $knownKeys = array_fill_keys($knownKeys, true);
        $deleted = 0;

        foreach ($this->storage->listObjects($disk) as $objectKey) {
            if (isset($knownKeys[$objectKey])) {
                continue;
            }

            $this->storage->delete($disk, $objectKey);
            $deleted++;
        }

        return $deleted;
    }
}
