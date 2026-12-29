<?php

declare(strict_types=1);

namespace DocumentVault\Tests;

use DocumentVault\DocumentVaultServiceProvider;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    protected function getPackageProviders($app): array
    {
        return [DocumentVaultServiceProvider::class];
    }
}
