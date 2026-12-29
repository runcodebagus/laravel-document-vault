<?php

declare(strict_types=1);

namespace DocumentVault\Contracts;

use DocumentVault\Encryption\WrappedKey;

interface KeyProvider
{
    public function wrap(string $dataKey): WrappedKey;

    public function unwrap(WrappedKey $wrappedKey): string;
}
