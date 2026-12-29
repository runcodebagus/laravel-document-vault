<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Feature;

use DocumentVault\Contracts\DocumentAuthorizer;
use DocumentVault\DocumentVault;
use DocumentVault\Models\SecureDocument;
use DocumentVault\Tests\TestCase;
use Illuminate\Support\Facades\Storage;

final class PublicApiTest extends TestCase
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

    public function test_stable_public_api_can_store_and_download(): void
    {
        $this->artisan('migrate')->assertExitCode(0);
        Storage::fake('minio');
        $this->app->bind(DocumentAuthorizer::class, fn (): DocumentAuthorizer => new class implements DocumentAuthorizer
        {
            public function authorizeDownload(SecureDocument $document, mixed $actor): void {}
        });
        $vault = $this->app->make(DocumentVault::class);
        $document = $vault->store('public API fixture', 'test', 'minio');

        self::assertSame('public API fixture', $vault->download($document, 'actor'));
    }
}
