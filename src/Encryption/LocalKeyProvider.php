<?php

declare(strict_types=1);

namespace DocumentVault\Encryption;

use DocumentVault\Contracts\KeyProvider;
use DocumentVault\Exceptions\EncryptionException;

final class LocalKeyProvider implements KeyProvider
{
    private const KEY_LENGTH = 32;

    private const ASSOCIATED_DATA = 'document-vault:key-wrap:v1';

    private const FORMAT_VERSION = 'dv-keywrap-v1';

    public function __construct(
        private readonly string $masterKey,
        private readonly string $keyVersion = 'local-v1',
        private readonly Aes256GcmEncryptor $encryptor = new Aes256GcmEncryptor,
    ) {
        if (strlen($this->masterKey) !== self::KEY_LENGTH) {
            throw new EncryptionException('Master key must be exactly 32 bytes.');
        }

        if ($this->keyVersion === '') {
            throw new EncryptionException('Key version cannot be empty.');
        }
    }

    public function wrap(string $dataKey): WrappedKey
    {
        if (strlen($dataKey) !== self::KEY_LENGTH) {
            throw new EncryptionException('Data key must be exactly 32 bytes.');
        }

        $payload = $this->encryptor->encrypt($dataKey, $this->masterKey, self::ASSOCIATED_DATA);

        return new WrappedKey(
            self::FORMAT_VERSION,
            $this->keyVersion,
            $payload->nonce,
            $payload->ciphertext,
            $payload->tag,
        );
    }

    public function unwrap(WrappedKey $wrappedKey): string
    {
        if ($wrappedKey->version !== self::FORMAT_VERSION || $wrappedKey->keyVersion !== $this->keyVersion) {
            throw new EncryptionException('Unsupported or unavailable wrapped key version.');
        }

        $dataKey = $this->encryptor->decrypt(
            new EncryptedPayload(
                'dv-aes256gcm-v1',
                $wrappedKey->nonce,
                $wrappedKey->ciphertext,
                $wrappedKey->tag,
            ),
            $this->masterKey,
            self::ASSOCIATED_DATA,
        );

        if (strlen($dataKey) !== self::KEY_LENGTH) {
            throw new EncryptionException('Unwrapped data key has an invalid length.');
        }

        return $dataKey;
    }
}
