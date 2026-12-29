<?php

declare(strict_types=1);

namespace DocumentVault\Services;

use DocumentVault\Contracts\AuditRecorder;
use DocumentVault\Contracts\DocumentAuthorizer;
use DocumentVault\Contracts\Encryptor;
use DocumentVault\Contracts\KeyProvider;
use DocumentVault\Encryption\DocumentEncryptionContext;
use DocumentVault\Encryption\EncryptedPayload;
use DocumentVault\Encryption\WrappedKey;
use DocumentVault\Enums\AuditAction;
use DocumentVault\Enums\AuditResult;
use DocumentVault\Exceptions\DocumentIntegrityFailed;
use DocumentVault\Exceptions\DocumentNotReadable;
use DocumentVault\Models\SecureDocument;
use DocumentVault\Storage\DocumentStorage;
use Illuminate\Auth\Access\AuthorizationException;

final class DocumentDownloader
{
    public function __construct(
        private readonly DocumentAuthorizer $authorizer,
        private readonly Encryptor $encryptor,
        private readonly KeyProvider $keyProvider,
        private readonly DocumentStorage $storage,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * Returns plaintext for the current MVP's small-payload encryption format.
     * An HTTP streaming response belongs in a framework adapter, not this service.
     */
    public function download(SecureDocument $document, mixed $actor): string
    {
        try {
            if (! $document->isReadable()) {
                throw new DocumentNotReadable('Document is expired, revoked, deleted, or unavailable.');
            }

            // Authorization must happen before storage reads, key resolution, or decryption.
            $this->authorizer->authorizeDownload($document, $actor);

            $ciphertext = $this->storage->read($document->disk, $document->object_key);

            if (! hash_equals($document->checksum ?? '', hash('sha256', $ciphertext))) {
                throw new DocumentIntegrityFailed('Stored document failed its ciphertext integrity check.');
            }

            $nonce = base64_decode($document->encryption_nonce, true);
            $tag = base64_decode($document->encryption_tag, true);

            if ($nonce === false || $tag === false) {
                throw new DocumentIntegrityFailed('Stored document encryption metadata is invalid.');
            }

            $dataKey = $this->keyProvider->unwrap(WrappedKey::fromStorageValue($document->wrapped_key));
            $payload = new EncryptedPayload($document->encryption_version, $nonce, $ciphertext, $tag);
            $plaintext = $this->encryptor->decrypt(
                $payload,
                $dataKey,
                DocumentEncryptionContext::forDocument($document->id, $document->type),
            );

            $this->audit->record($document, AuditAction::Downloaded, AuditResult::Success, $actor);

            return $plaintext;
        } catch (AuthorizationException $exception) {
            $this->recordDenied($document, $actor, 'authorization_denied');
            throw $exception;
        } catch (DocumentNotReadable $exception) {
            $this->recordDenied($document, $actor, 'document_not_readable');
            throw $exception;
        } catch (\Throwable $exception) {
            $this->recordFailure($document, $actor, $exception);
            throw $exception;
        }
    }

    private function recordDenied(SecureDocument $document, mixed $actor, string $reason): void
    {
        try {
            $this->audit->record($document, AuditAction::AccessDenied, AuditResult::Denied, $actor, $reason);
        } catch (\Throwable) {
            // Preserve the original authorization/readability error.
        }
    }

    private function recordFailure(SecureDocument $document, mixed $actor, \Throwable $exception): void
    {
        $this->audit->record(
            $document,
            AuditAction::Downloaded,
            AuditResult::Failure,
            $actor,
            $exception instanceof DocumentIntegrityFailed ? 'integrity_failed' : 'download_failed',
        );
    }
}
