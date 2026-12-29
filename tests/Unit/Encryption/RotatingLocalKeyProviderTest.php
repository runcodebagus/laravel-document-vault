<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Unit\Encryption;

use DocumentVault\Encryption\RotatingLocalKeyProvider;
use PHPUnit\Framework\TestCase;

final class RotatingLocalKeyProviderTest extends TestCase
{
    public function test_new_writes_use_active_key_while_old_keys_remain_readable(): void
    {
        $oldKey = random_bytes(32);
        $newKey = random_bytes(32);
        $dataKey = random_bytes(32);
        $oldProvider = new RotatingLocalKeyProvider(['v1' => $oldKey], 'v1');
        $oldWrapped = $oldProvider->wrap($dataKey);
        $rotatedProvider = new RotatingLocalKeyProvider(['v1' => $oldKey, 'v2' => $newKey], 'v2');

        self::assertSame('v1', $oldWrapped->keyVersion);
        self::assertSame($dataKey, $rotatedProvider->unwrap($oldWrapped));
        self::assertSame('v2', $rotatedProvider->wrap($dataKey)->keyVersion);
    }
}
