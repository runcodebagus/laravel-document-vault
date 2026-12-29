<?php

declare(strict_types=1);

namespace DocumentVault\Storage;

use DocumentVault\Exceptions\StorageOperationFailed;

final class OpaqueObjectKeyGenerator
{
    public function generate(): string
    {
        try {
            $identifier = bin2hex(random_bytes(16));
        } catch (\Throwable $exception) {
            throw new StorageOperationFailed('Unable to generate an object key.', 0, $exception);
        }

        return "vault/{$identifier}/payload.bin";
    }
}
