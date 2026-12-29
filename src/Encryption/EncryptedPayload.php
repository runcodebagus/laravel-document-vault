<?php

declare(strict_types=1);

namespace DocumentVault\Encryption;

use InvalidArgumentException;

final readonly class EncryptedPayload
{
    public function __construct(
        public string $version,
        public string $nonce,
        public string $ciphertext,
        public string $tag,
    ) {
        if ($version === '' || $nonce === '' || $tag === '') {
            throw new InvalidArgumentException('Encrypted payload metadata cannot be empty.');
        }
    }
}
