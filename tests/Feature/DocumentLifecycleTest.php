<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Feature;

use DocumentVault\Enums\DocumentStatus;
use DocumentVault\Exceptions\DocumentNotReadable;
use DocumentVault\Models\SecureDocument;
use DocumentVault\Services\DocumentDownloader;
use DocumentVault\Services\DocumentLifecycle;
use DocumentVault\Services\DocumentUploader;
use DocumentVault\Tests\TestCase;
use Illuminate\Support\Facades\Storage;

final class DocumentLifecycleTest extends TestCase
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

    public function test_revoke_disables_download_and_records_audit(): void
    {
        $document = $this->upload();
        $this->app->make(DocumentLifecycle::class)->revoke($document, reason: 'manual_review');

        self::assertSame(DocumentStatus::Revoked, $document->fresh()->status);
        self::assertDatabaseHas('document_audits', [
            'document_id' => $document->id,
            'action' => 'revoked',
            'result' => 'success',
        ]);

        $this->expectException(DocumentNotReadable::class);
        $this->app->make(DocumentDownloader::class)->download($document->fresh(), actor: 'reviewer');
    }

    public function test_expire_due_marks_only_due_documents(): void
    {
        $due = $this->upload(expiresAt: now()->subMinute());
        $future = $this->upload(expiresAt: now()->addMinute());

        $count = $this->app->make(DocumentLifecycle::class)->expireDue();

        self::assertSame(1, $count);
        self::assertSame(DocumentStatus::Expired, $due->fresh()->status);
        self::assertSame(DocumentStatus::Active, $future->fresh()->status);
        self::assertDatabaseHas('document_audits', [
            'document_id' => $due->id,
            'action' => 'expired',
            'result' => 'success',
        ]);
    }

    public function test_delete_disables_document_and_removes_object(): void
    {
        $document = $this->upload();
        self::assertTrue(Storage::disk('minio')->exists($document->object_key));

        $this->app->make(DocumentLifecycle::class)->delete($document, reason: 'retention_complete');

        self::assertSame(DocumentStatus::Deleted, SecureDocument::withTrashed()->findOrFail($document->id)->status);
        self::assertFalse(Storage::disk('minio')->exists($document->object_key));
        self::assertDatabaseHas('document_audits', [
            'document_id' => $document->id,
            'action' => 'deleted',
            'result' => 'success',
        ]);
    }

    public function test_orphan_cleanup_only_removes_untracked_vault_objects(): void
    {
        $document = $this->upload();
        Storage::disk('minio')->put('vault/orphan/payload.bin', 'orphan');
        Storage::disk('minio')->put('other-app/keep.txt', 'keep');

        $deleted = $this->app->make(DocumentLifecycle::class)->cleanOrphans('minio');

        self::assertSame(1, $deleted);
        self::assertTrue(Storage::disk('minio')->exists($document->object_key));
        self::assertFalse(Storage::disk('minio')->exists('vault/orphan/payload.bin'));
        self::assertTrue(Storage::disk('minio')->exists('other-app/keep.txt'));
    }

    private function upload(?\DateTimeInterface $expiresAt = null): SecureDocument
    {
        return $this->app->make(DocumentUploader::class)->store(
            plaintext: 'sensitive KTP fixture',
            type: 'identity_card',
            disk: 'minio',
            expiresAt: $expiresAt,
        );
    }
}
