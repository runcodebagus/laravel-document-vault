<?php

declare(strict_types=1);

namespace DocumentVault\Contracts;

use DocumentVault\Encryption\EncryptedPayload;

interface Encryptor
{
    public function encrypt(string $plaintext, string $key, string $associatedData = ''): EncryptedPayload;

    public function decrypt(EncryptedPayload $payload, string $key, string $associatedData = ''): string;
}
