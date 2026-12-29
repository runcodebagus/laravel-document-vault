<?php

declare(strict_types=1);

namespace DocumentVault\Storage;

use DocumentVault\Exceptions\StorageOperationFailed;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;

final class DocumentStorage
{
    public function __construct(
        private readonly FilesystemFactory $filesystem,
        private readonly OpaqueObjectKeyGenerator $objectKeys = new OpaqueObjectKeyGenerator,
    ) {}

    public function generateObjectKey(): string
    {
        return $this->objectKeys->generate();
    }

    public function write(string $disk, string $objectKey, string $ciphertext): void
    {
        $this->run($disk, $objectKey, 'write', function (Filesystem $filesystem) use ($objectKey, $ciphertext): bool {
            return $filesystem->put($objectKey, $ciphertext, ['visibility' => 'private']);
        });
    }

    public function read(string $disk, string $objectKey): string
    {
        try {
            $contents = $this->filesystem->disk($disk)->get($objectKey);
        } catch (\Throwable $exception) {
            throw new StorageOperationFailed('Document storage operation failed: read.', 0, $exception);
        }

        if ($contents === null) {
            throw StorageOperationFailed::forOperation('read');
        }

        return $contents;
    }

    public function delete(string $disk, string $objectKey): void
    {
        $this->run($disk, $objectKey, 'delete', function (Filesystem $filesystem) use ($objectKey): bool {
            return $filesystem->delete($objectKey);
        });
    }

    public function exists(string $disk, string $objectKey): bool
    {
        return $this->filesystem->disk($disk)->exists($objectKey);
    }

    /**
     * Lists only objects below the package-owned prefix.
     *
     * @return list<string>
     */
    public function listObjects(string $disk, string $prefix = 'vault'): array
    {
        return array_values(array_filter(
            $this->filesystem->disk($disk)->allFiles($prefix),
            static fn (string $objectKey): bool => str_starts_with($objectKey, $prefix.'/'),
        ));
    }

    private function run(string $disk, string $objectKey, string $operation, callable $callback): void
    {
        try {
            $result = $callback($this->filesystem->disk($disk));
        } catch (\Throwable $exception) {
            throw new StorageOperationFailed(
                "Document storage operation failed: {$operation}.",
                0,
                $exception,
            );
        }

        if ($result !== true) {
            throw StorageOperationFailed::forOperation($operation);
        }
    }
}
