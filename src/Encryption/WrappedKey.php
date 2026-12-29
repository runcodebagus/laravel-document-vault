<?php

declare(strict_types=1);

namespace DocumentVault\Encryption;

use InvalidArgumentException;

final readonly class WrappedKey
{
    public function __construct(
        public string $version,
        public string $keyVersion,
        public string $nonce,
        public string $ciphertext,
        public string $tag,
    ) {
        if ($version === '' || $keyVersion === '' || $nonce === '' || $tag === '') {
            throw new InvalidArgumentException('Wrapped key metadata cannot be empty.');
        }
    }

    public function toStorageValue(): string
    {
        return base64_encode(json_encode([
            'version' => $this->version,
            'key_version' => $this->keyVersion,
            'nonce' => base64_encode($this->nonce),
            'ciphertext' => base64_encode($this->ciphertext),
            'tag' => base64_encode($this->tag),
        ], JSON_THROW_ON_ERROR));
    }

    public static function fromStorageValue(string $value): self
    {
        $decoded = base64_decode($value, true);

        if ($decoded === false) {
            throw new InvalidArgumentException('Wrapped key is not valid base64.');
        }

        try {
            $data = json_decode($decoded, true, 5, JSON_THROW_ON_ERROR);
            $nonce = base64_decode((string) ($data['nonce'] ?? ''), true);
            $ciphertext = base64_decode((string) ($data['ciphertext'] ?? ''), true);
            $tag = base64_decode((string) ($data['tag'] ?? ''), true);
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException('Wrapped key has an invalid format.', 0, $exception);
        }

        if ($nonce === false || $ciphertext === false || $tag === false) {
            throw new InvalidArgumentException('Wrapped key contains invalid binary data.');
        }

        return new self(
            (string) ($data['version'] ?? ''),
            (string) ($data['key_version'] ?? ''),
            $nonce,
            $ciphertext,
            $tag,
        );
    }
}
