<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Unit\Encryption;

use DocumentVault\Encryption\Aes256GcmEncryptor;
use DocumentVault\Encryption\EncryptedPayload;
use DocumentVault\Exceptions\EncryptionException;
use PHPUnit\Framework\TestCase;

final class Aes256GcmEncryptorTest extends TestCase
{
    public function test_it_round_trips_plaintext(): void
    {
        $encryptor = new Aes256GcmEncryptor;
        $key = random_bytes(32);

        $payload = $encryptor->encrypt('sensitive document', $key, 'document:123');

        self::assertNotSame('sensitive document', $payload->ciphertext);
        self::assertSame('sensitive document', $encryptor->decrypt($payload, $key, 'document:123'));
    }

    public function test_tampering_fails_authentication(): void
    {
        $encryptor = new Aes256GcmEncryptor;
        $key = random_bytes(32);
        $payload = $encryptor->encrypt('sensitive document', $key);

        $tampered = new EncryptedPayload(
            $payload->version,
            $payload->nonce,
            $payload->ciphertext.'tampered',
            $payload->tag,
        );

        $this->expectException(EncryptionException::class);
        $encryptor->decrypt($tampered, $key);
    }

    public function test_wrong_key_and_associated_data_fail(): void
    {
        $encryptor = new Aes256GcmEncryptor;
        $key = random_bytes(32);
        $payload = $encryptor->encrypt('sensitive document', $key, 'document:123');

        $this->expectException(EncryptionException::class);
        $encryptor->decrypt($payload, random_bytes(32), 'document:123');
    }

    public function test_invalid_key_length_is_rejected(): void
    {
        $encryptor = new Aes256GcmEncryptor;

        $this->expectException(EncryptionException::class);
        $encryptor->encrypt('sensitive document', 'short-key');
    }
}
