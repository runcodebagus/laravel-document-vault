<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Feature;

use DocumentVault\Exceptions\DocumentTooLarge;
use DocumentVault\Exceptions\EncryptionException;
use DocumentVault\Models\DocumentAudit;
use DocumentVault\Services\DocumentUploader;
use DocumentVault\Tests\TestCase;
use Illuminate\Support\Facades\Storage;

final class DocumentUploaderTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('document-vault.master_key', base64_encode(random_bytes(32)));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate')->assertExitCode(0);
        Storage::fake('minio');
    }

    public function test_it_encrypts_and_persists_a_document(): void
    {
        $plaintext = 'sensitive KTP fixture';
        $document = $this->app->make(DocumentUploader::class)->store(
            plaintext: $plaintext,
            type: 'identity_card',
            disk: 'minio',
            mimeType: 'image/jpeg',
        );

        self::assertSame('active', $document->status->value);
        self::assertSame(strlen($plaintext), $document->size);
        self::assertNotEmpty($document->encryption_nonce);
        self::assertNotEmpty($document->encryption_tag);
        self::assertDatabaseHas('secure_documents', ['id' => $document->id]);
        self::assertDatabaseHas('document_audits', [
            'document_id' => $document->id,
            'action' => 'stored',
            'result' => 'success',
        ]);
        $audit = DocumentAudit::query()->where('document_id', $document->id)->firstOrFail();
        self::assertSame(64, strlen($audit->entry_hash));

        $ciphertext = Storage::disk('minio')->get($document->object_key);

        self::assertNotFalse($ciphertext);
        self::assertNotSame($plaintext, $ciphertext);
        self::assertStringNotContainsString($plaintext, (string) $ciphertext);
    }

    public function test_it_rejects_payloads_above_the_configured_limit(): void
    {
        $this->app['config']->set('document-vault.max_plaintext_bytes', 4);

        $this->expectException(DocumentTooLarge::class);

        $this->app->make(DocumentUploader::class)->store(
            plaintext: '12345',
            type: 'identity_card',
            disk: 'minio',
        );
    }

    public function test_it_rejects_an_empty_document_type(): void
    {
        $this->expectException(EncryptionException::class);

        $this->app->make(DocumentUploader::class)->store(
            plaintext: 'sensitive KTP fixture',
            type: '',
            disk: 'minio',
        );
    }
}
