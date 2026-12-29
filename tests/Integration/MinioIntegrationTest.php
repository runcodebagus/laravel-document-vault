<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Integration;

use Aws\S3\S3Client;
use DocumentVault\Contracts\DocumentAuthorizer;
use DocumentVault\Models\SecureDocument;
use DocumentVault\Services\DocumentDownloader;
use DocumentVault\Services\DocumentLifecycle;
use DocumentVault\Services\DocumentUploader;
use DocumentVault\Tests\TestCase;
use Illuminate\Support\Facades\Storage;

final class MinioIntegrationTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        if (getenv('DOCUMENT_VAULT_RUN_MINIO_TESTS') !== '1') {
            return;
        }

        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('document-vault.master_key', base64_encode(random_bytes(32)));
        $app['config']->set('filesystems.disks.minio-integration', [
            'driver' => 's3',
            'key' => getenv('MINIO_ACCESS_KEY') ?: 'minioadmin',
            'secret' => getenv('MINIO_SECRET_KEY') ?: 'minioadmin',
            'region' => getenv('MINIO_REGION') ?: 'us-east-1',
            'bucket' => getenv('MINIO_BUCKET') ?: 'document-vault-test',
            'endpoint' => getenv('MINIO_ENDPOINT') ?: 'http://127.0.0.1:9000',
            'use_path_style_endpoint' => true,
            'throw' => true,
            'visibility' => 'private',
        ]);
    }

    protected function setUp(): void
    {
        if (getenv('DOCUMENT_VAULT_RUN_MINIO_TESTS') !== '1') {
            $this->markTestSkipped('Set DOCUMENT_VAULT_RUN_MINIO_TESTS=1 to run MinIO integration tests.');
        }

        if (! class_exists('League\\Flysystem\\AwsS3V3\\AwsS3V3Adapter')) {
            $this->markTestSkipped('Install league/flysystem-aws-s3-v3 to run MinIO integration tests.');
        }

        parent::setUp();

        $this->ensureBucketExists();
        $this->artisan('migrate')->assertExitCode(0);
        $this->app->bind(DocumentAuthorizer::class, fn (): DocumentAuthorizer => new class implements DocumentAuthorizer
        {
            public function authorizeDownload(SecureDocument $document, mixed $actor): void {}
        });
    }

    public function test_real_minio_round_trip_and_cleanup(): void
    {
        $plaintext = 'real MinIO integration fixture';
        $document = $this->app->make(DocumentUploader::class)->store(
            plaintext: $plaintext,
            type: 'integration_fixture',
            disk: 'minio-integration',
        );

        $ciphertext = Storage::disk('minio-integration')->get($document->object_key);

        self::assertNotSame($plaintext, $ciphertext);
        self::assertSame(
            $plaintext,
            $this->app->make(DocumentDownloader::class)->download($document, actor: 'integration-test'),
        );

        $this->app->make(DocumentLifecycle::class)->delete($document);

        self::assertFalse(Storage::disk('minio-integration')->exists($document->object_key));
    }

    private function ensureBucketExists(): void
    {
        $client = new S3Client([
            'version' => 'latest',
            'region' => getenv('MINIO_REGION') ?: 'us-east-1',
            'endpoint' => getenv('MINIO_ENDPOINT') ?: 'http://127.0.0.1:9000',
            'use_path_style_endpoint' => true,
            'credentials' => [
                'key' => getenv('MINIO_ACCESS_KEY') ?: 'minioadmin',
                'secret' => getenv('MINIO_SECRET_KEY') ?: 'minioadmin',
            ],
        ]);
        $bucket = getenv('MINIO_BUCKET') ?: 'document-vault-test';

        try {
            $client->headBucket(['Bucket' => $bucket]);
        } catch (\Throwable) {
            $client->createBucket(['Bucket' => $bucket]);
        }
    }
}
