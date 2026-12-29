<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Feature;

use DocumentVault\Contracts\DocumentAuthorizer;
use DocumentVault\Enums\DocumentStatus;
use DocumentVault\Exceptions\DocumentIntegrityFailed;
use DocumentVault\Exceptions\DocumentNotReadable;
use DocumentVault\Models\SecureDocument;
use DocumentVault\Services\DocumentDownloader;
use DocumentVault\Services\DocumentUploader;
use DocumentVault\Tests\TestCase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;

final class DocumentDownloaderTest extends TestCase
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
        $this->app->bind(DocumentAuthorizer::class, fn (): DocumentAuthorizer => new class implements DocumentAuthorizer
        {
            public function authorizeDownload(SecureDocument $document, mixed $actor): void {}
        });
    }

    public function test_authorized_actor_can_download_plaintext(): void
    {
        $plaintext = 'sensitive KTP fixture';
        $document = $this->upload($plaintext);

        $result = $this->app->make(DocumentDownloader::class)->download($document, actor: 'reviewer');

        self::assertSame($plaintext, $result);
        self::assertDatabaseHas('document_audits', [
            'document_id' => $document->id,
            'action' => 'downloaded',
            'result' => 'success',
        ]);
    }

    public function test_revoked_document_is_not_read_or_decrypted(): void
    {
        $document = $this->upload('sensitive KTP fixture');
        $document->status = DocumentStatus::Revoked;

        try {
            $this->app->make(DocumentDownloader::class)->download($document, actor: 'reviewer');
            self::fail('Expected revoked document to be rejected.');
        } catch (DocumentNotReadable) {
            // Expected.
        }

        self::assertDatabaseHas('document_audits', [
            'document_id' => $document->id,
            'action' => 'access_denied',
            'result' => 'denied',
        ]);
    }

    public function test_tampered_ciphertext_is_rejected(): void
    {
        $document = $this->upload('sensitive KTP fixture');
        Storage::disk('minio')->put($document->object_key, 'tampered');

        try {
            $this->app->make(DocumentDownloader::class)->download($document, actor: 'reviewer');
            self::fail('Expected tampered ciphertext to be rejected.');
        } catch (DocumentIntegrityFailed) {
            // Expected.
        }

        self::assertDatabaseHas('document_audits', [
            'document_id' => $document->id,
            'action' => 'downloaded',
            'result' => 'failure',
        ]);
    }

    public function test_denied_actor_cannot_trigger_a_download(): void
    {
        $document = $this->upload('sensitive KTP fixture');
        $this->app->bind(DocumentAuthorizer::class, fn (): DocumentAuthorizer => new class implements DocumentAuthorizer
        {
            public function authorizeDownload(SecureDocument $document, mixed $actor): void
            {
                throw new AuthorizationException('Denied for test.');
            }
        });
        $this->app->forgetInstance(DocumentDownloader::class);

        try {
            $this->app->make(DocumentDownloader::class)->download($document, actor: 'untrusted-user');
            self::fail('Expected denied actor to be rejected.');
        } catch (AuthorizationException) {
            // Expected.
        }

        self::assertDatabaseHas('document_audits', [
            'document_id' => $document->id,
            'action' => 'access_denied',
            'result' => 'denied',
        ]);
    }

    private function upload(string $plaintext): SecureDocument
    {
        return $this->app->make(DocumentUploader::class)->store(
            plaintext: $plaintext,
            type: 'identity_card',
            disk: 'minio',
        );
    }
}
