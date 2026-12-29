<?php

declare(strict_types=1);

namespace DocumentVault\Exceptions;

use RuntimeException;

final class StorageOperationFailed extends RuntimeException
{
    public static function forOperation(string $operation): self
    {
        return new self("Document storage operation failed: {$operation}.");
    }
}
