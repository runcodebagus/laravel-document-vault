<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Unit\Storage;

use DocumentVault\Storage\OpaqueObjectKeyGenerator;
use PHPUnit\Framework\TestCase;

final class OpaqueObjectKeyGeneratorTest extends TestCase
{
    public function test_it_generates_opaque_payload_keys(): void
    {
        $generator = new OpaqueObjectKeyGenerator;

        $first = $generator->generate();
        $second = $generator->generate();

        self::assertMatchesRegularExpression('/^vault\/[a-f0-9]{32}\/payload\.bin$/', $first);
        self::assertNotSame($first, $second);
    }
}
