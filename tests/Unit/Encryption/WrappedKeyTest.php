<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Unit\Encryption;

use DocumentVault\Encryption\WrappedKey;
use PHPUnit\Framework\TestCase;

final class WrappedKeyTest extends TestCase
{
    public function test_it_round_trips_storage_serialization(): void
    {
        $wrappedKey = new WrappedKey(
            'dv-keywrap-v1',
            'local-v1',
            random_bytes(12),
            random_bytes(32),
            random_bytes(16),
        );

        $restored = WrappedKey::fromStorageValue($wrappedKey->toStorageValue());

        self::assertSame($wrappedKey->version, $restored->version);
        self::assertSame($wrappedKey->keyVersion, $restored->keyVersion);
        self::assertSame($wrappedKey->nonce, $restored->nonce);
        self::assertSame($wrappedKey->ciphertext, $restored->ciphertext);
        self::assertSame($wrappedKey->tag, $restored->tag);
    }
}
