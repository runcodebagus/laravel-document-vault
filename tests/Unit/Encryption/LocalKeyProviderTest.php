<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Unit\Encryption;

use DocumentVault\Encryption\LocalKeyProvider;
use DocumentVault\Exceptions\EncryptionException;
use PHPUnit\Framework\TestCase;

final class LocalKeyProviderTest extends TestCase
{
    public function test_it_wraps_and_unwraps_a_data_key(): void
    {
        $provider = new LocalKeyProvider(random_bytes(32));
        $dataKey = random_bytes(32);

        $wrapped = $provider->wrap($dataKey);

        self::assertNotSame($dataKey, $wrapped->ciphertext);
        self::assertSame($dataKey, $provider->unwrap($wrapped));
    }

    public function test_a_different_master_key_cannot_unwrap_the_data_key(): void
    {
        $provider = new LocalKeyProvider(random_bytes(32));
        $wrapped = $provider->wrap(random_bytes(32));
        $otherProvider = new LocalKeyProvider(random_bytes(32));

        $this->expectException(EncryptionException::class);
        $otherProvider->unwrap($wrapped);
    }
}
