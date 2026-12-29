<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Feature\Storage;

use DocumentVault\Exceptions\StorageOperationFailed;
use DocumentVault\Storage\DocumentStorage;
use DocumentVault\Tests\TestCase;
use Illuminate\Support\Facades\Storage;

final class DocumentStorageTest extends TestCase
{
    private DocumentStorage $documentStorage;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('minio');
        $this->documentStorage = new DocumentStorage(Storage::getFacadeRoot());
    }

    public function test_it_writes_reads_and_deletes_ciphertext(): void
    {
        $objectKey = $this->documentStorage->generateObjectKey();
        $ciphertext = random_bytes(64);

        $this->documentStorage->write('minio', $objectKey, $ciphertext);

        self::assertTrue($this->documentStorage->exists('minio', $objectKey));
        self::assertSame($ciphertext, $this->documentStorage->read('minio', $objectKey));

        $this->documentStorage->delete('minio', $objectKey);

        self::assertFalse($this->documentStorage->exists('minio', $objectKey));
    }

    public function test_generated_key_does_not_include_a_user_filename(): void
    {
        $objectKey = $this->documentStorage->generateObjectKey();

        self::assertStringNotContainsString('ktp', $objectKey);
        self::assertStringNotContainsString('.jpg', $objectKey);
    }

    public function test_missing_object_is_normalized_to_storage_failure(): void
    {
        $this->expectException(StorageOperationFailed::class);

        $this->documentStorage->read('minio', 'vault/missing/payload.bin');
    }
}
