<?php

declare(strict_types=1);

namespace DocumentVault\Tests\Unit;

use DocumentVault\DocumentVaultServiceProvider;
use DocumentVault\Storage\DocumentStorage;
use DocumentVault\Tests\TestCase;

final class PackageBootstrapTest extends TestCase
{
    public function test_the_package_service_provider_can_boot(): void
    {
        $this->assertInstanceOf(
            DocumentVaultServiceProvider::class,
            $this->app->getProvider(DocumentVaultServiceProvider::class),
        );
    }

    public function test_document_storage_is_registered(): void
    {
        self::assertInstanceOf(DocumentStorage::class, $this->app->make(DocumentStorage::class));
    }
}
