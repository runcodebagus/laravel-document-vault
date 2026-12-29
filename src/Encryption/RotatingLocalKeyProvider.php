<?php

declare(strict_types=1);

namespace DocumentVault\Encryption;

use DocumentVault\Contracts\KeyProvider;
use DocumentVault\Exceptions\EncryptionException;

final class RotatingLocalKeyProvider implements KeyProvider
{
    /** @param array<string, string> $keys */
    public function __construct(
        private readonly array $keys,
        private readonly string $activeVersion,
        private readonly Aes256GcmEncryptor $encryptor = new Aes256GcmEncryptor,
    ) {
        if ($this->keys === [] || ! isset($this->keys[$this->activeVersion])) {
            throw new EncryptionException('Active encryption key version is not available.');
        }

        foreach ($this->keys as $key) {
            if (strlen($key) !== 32) {
                throw new EncryptionException('Every encryption key must be exactly 32 bytes.');
            }
        }
    }

    public function wrap(string $dataKey): WrappedKey
    {
        if (strlen($dataKey) !== 32) {
            throw new EncryptionException('Data key must be exactly 32 bytes.');
        }

        $payload = $this->encryptor->encrypt(
            $dataKey,
            $this->keys[$this->activeVersion],
            'document-vault:key-wrap:v1',
        );

        return new WrappedKey(
            'dv-keywrap-v1',
            $this->activeVersion,
            $payload->nonce,
            $payload->ciphertext,
            $payload->tag,
        );
    }

    public function unwrap(WrappedKey $wrappedKey): string
    {
        $masterKey = $this->keys[$wrappedKey->keyVersion] ?? null;

        if ($masterKey === null || $wrappedKey->version !== 'dv-keywrap-v1') {
            throw new EncryptionException('Wrapped key version is not available.');
        }

        $dataKey = $this->encryptor->decrypt(
            new EncryptedPayload(
                'dv-aes256gcm-v1',
                $wrappedKey->nonce,
                $wrappedKey->ciphertext,
                $wrappedKey->tag,
            ),
            $masterKey,
            'document-vault:key-wrap:v1',
        );

        if (strlen($dataKey) !== 32) {
            throw new EncryptionException('Unwrapped data key has an invalid length.');
        }

        return $dataKey;
    }
}
