<?php

declare(strict_types=1);

namespace DocumentVault\Services;

use DateTimeInterface;
use DocumentVault\Contracts\AuditRecorder;
use DocumentVault\Contracts\Encryptor;
use DocumentVault\Contracts\KeyProvider;
use DocumentVault\Encryption\DocumentEncryptionContext;
use DocumentVault\Enums\AuditAction;
use DocumentVault\Enums\AuditResult;
use DocumentVault\Exceptions\DocumentTooLarge;
use DocumentVault\Exceptions\EncryptionException;
use DocumentVault\Models\SecureDocument;
use DocumentVault\Storage\DocumentStorage;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;

final class DocumentUploader
{
    public function __construct(
        private readonly Encryptor $encryptor,
        private readonly KeyProvider $keyProvider,
        private readonly DocumentStorage $storage,
        private readonly ConnectionResolverInterface $connections,
        private readonly AuditRecorder $audit,
        private readonly int $maxPlaintextBytes,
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
        if ($type === '') {
            throw new EncryptionException('Document type cannot be empty.');
        }

        if (strlen($plaintext) > $this->maxPlaintextBytes) {
            throw new DocumentTooLarge('Document exceeds the configured maximum size.');
        }

        $documentId = (string) str()->uuid();
        $dataKey = random_bytes(32);
        $context = DocumentEncryptionContext::forDocument($documentId, $type);
        $payload = $this->encryptor->encrypt($plaintext, $dataKey, $context);
        $wrappedKey = $this->keyProvider->wrap($dataKey);
        $objectKey = $this->storage->generateObjectKey();

        $document = new SecureDocument([
            'tenant_id' => $tenantId,
            'type' => $type,
            'status' => 'active',
            'disk' => $disk,
            'object_key' => $objectKey,
            'mime_type' => $mimeType,
            'size' => strlen($plaintext),
            'checksum' => hash('sha256', $payload->ciphertext),
            'encryption_version' => $payload->version,
            'encryption_nonce' => base64_encode($payload->nonce),
            'encryption_tag' => base64_encode($payload->tag),
            'key_version' => $wrappedKey->keyVersion,
            'wrapped_key' => $wrappedKey->toStorageValue(),
            'expires_at' => $expiresAt,
        ]);
        $document->id = $documentId;

        if ($owner !== null) {
            $document->owner_type = $owner->getMorphClass();
            $document->owner_id = (string) $owner->getKey();
        }

        $this->storage->write($disk, $objectKey, $payload->ciphertext);

        try {
            $this->connections->connection()->transaction(function () use ($document, $actor): void {
                $document->save();
                $this->audit->record($document, AuditAction::Stored, AuditResult::Success, $actor);
            });
        } catch (\Throwable $exception) {
            try {
                $this->storage->delete($disk, $objectKey);
            } catch (\Throwable) {
                // The original persistence exception is more useful to the caller.
            }

            throw $exception;
        }

        return $document;
    }
}
