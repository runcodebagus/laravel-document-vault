<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Feature;

use DocumentVault\Enums\DocumentStatus;
use DocumentVault\Models\SecureDocument;
use DocumentVault\Tests\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

final class DomainSchemaTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    public function test_package_migrations_create_the_domain_tables(): void
    {
        $this->artisan('migrate')->assertExitCode(0);

        self::assertTrue(Schema::hasTable('secure_documents'));
        self::assertTrue(Schema::hasTable('document_audits'));
        self::assertTrue(Schema::hasColumns('secure_documents', [
            'id',
            'object_key',
            'wrapped_key',
            'encryption_version',
            'key_version',
            'expires_at',
        ]));
    }

    public function test_active_document_is_readable_until_expiration(): void
    {
        $document = new SecureDocument([
            'status' => DocumentStatus::Active,
            'expires_at' => now()->addMinute(),
        ]);

        self::assertTrue($document->isReadable());

        $document->expires_at = Carbon::now()->subMinute();

        self::assertFalse($document->isReadable());
    }

    public function test_revoked_document_is_not_readable(): void
    {
        $document = new SecureDocument([
            'status' => DocumentStatus::Revoked,
        ]);

        self::assertFalse($document->isReadable());
    }
}
