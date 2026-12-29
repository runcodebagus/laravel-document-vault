<?php

declare(strict_types=1);

namespace DocumentVault\Encryption;

final class DocumentEncryptionContext
{
    public static function forDocument(string $documentId, string $type): string
    {
        return "document-vault:document:v1:{$documentId}:{$type}";
    }
}
