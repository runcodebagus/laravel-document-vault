<?php

declare(strict_types=1);

namespace DocumentVault\Encryption;

use DocumentVault\Contracts\Encryptor;
use DocumentVault\Exceptions\EncryptionException;

final class Aes256GcmEncryptor implements Encryptor
{
    private const CIPHER = 'aes-256-gcm';

    private const KEY_LENGTH = 32;

    private const NONCE_LENGTH = 12;

    private const TAG_LENGTH = 16;

    private const FORMAT_VERSION = 'dv-aes256gcm-v1';

    public function encrypt(string $plaintext, string $key, string $associatedData = ''): EncryptedPayload
    {
        $this->assertKey($key);

        try {
            $nonce = random_bytes(self::NONCE_LENGTH);
        } catch (\Throwable $exception) {
            throw new EncryptionException('Unable to generate encryption nonce.', 0, $exception);
        }

        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $associatedData,
            self::TAG_LENGTH,
        );

        if ($ciphertext === false || strlen($tag) !== self::TAG_LENGTH) {
            throw new EncryptionException('Unable to encrypt payload.');
        }

        return new EncryptedPayload(self::FORMAT_VERSION, $nonce, $ciphertext, $tag);
    }

    public function decrypt(EncryptedPayload $payload, string $key, string $associatedData = ''): string
    {
        $this->assertKey($key);

        if ($payload->version !== self::FORMAT_VERSION
            || strlen($payload->nonce) !== self::NONCE_LENGTH
            || strlen($payload->tag) !== self::TAG_LENGTH) {
            throw new EncryptionException('Unsupported or invalid encrypted payload.');
        }

        $plaintext = openssl_decrypt(
            $payload->ciphertext,
            self::CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $payload->nonce,
            $payload->tag,
            $associatedData,
        );

        if ($plaintext === false) {
            throw new EncryptionException('Unable to decrypt or authenticate payload.');
        }

        return $plaintext;
    }

    private function assertKey(string $key): void
    {
        if (strlen($key) !== self::KEY_LENGTH) {
            throw new EncryptionException('Encryption key must be exactly 32 bytes.');
        }
    }
}
