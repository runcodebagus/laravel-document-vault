<?php

declare(strict_types=1);

namespace DocumentVault;

use DocumentVault\Audit\DatabaseAuditRecorder;
use DocumentVault\Authorization\LaravelDocumentAuthorizer;
use DocumentVault\Contracts\AuditRecorder;
use DocumentVault\Contracts\DocumentAuthorizer;
use DocumentVault\Contracts\Encryptor;
use DocumentVault\Contracts\KeyProvider;
use DocumentVault\Encryption\Aes256GcmEncryptor;
use DocumentVault\Encryption\LocalKeyProvider;
use DocumentVault\Encryption\RotatingLocalKeyProvider;
use DocumentVault\Services\DocumentDownloader;
use DocumentVault\Services\DocumentLifecycle;
use DocumentVault\Services\DocumentUploader;
use DocumentVault\Storage\DocumentStorage;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;

final class DocumentVaultServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/document-vault.php', 'document-vault');

        $this->app->singleton(Encryptor::class, Aes256GcmEncryptor::class);
        $this->app->singleton(DocumentAuthorizer::class, LaravelDocumentAuthorizer::class);
        $this->app->singleton(AuditRecorder::class, function ($app): DatabaseAuditRecorder {
            $encodedKey = $app['config']->get('document-vault.master_key');
            $masterKey = is_string($encodedKey) ? base64_decode($encodedKey, true) : false;

            if ($masterKey === false) {
                throw new \RuntimeException('An audit key or master key is required.');
            }

            $auditKey = hash_hmac('sha256', 'document-vault:audit:v1', $masterKey, true);

            return new DatabaseAuditRecorder(
                $app->bound(Request::class) ? $app->make(Request::class) : null,
                $auditKey,
            );
        });

        $this->app->singleton(KeyProvider::class, function ($app): KeyProvider {
            $keyRing = $app['config']->get('document-vault.key_ring');

            if (is_string($keyRing) && $keyRing !== '') {
                $decoded = json_decode($keyRing, true, 5, JSON_THROW_ON_ERROR);
                $keys = [];

                foreach ($decoded as $version => $encodedKey) {
                    $key = base64_decode((string) $encodedKey, true);

                    if ($key === false) {
                        throw new \RuntimeException('DOCUMENT_VAULT_KEY_RING contains invalid base64.');
                    }

                    $keys[(string) $version] = $key;
                }

                return new RotatingLocalKeyProvider(
                    $keys,
                    (string) $app['config']->get('document-vault.active_key_version', 'local-v1'),
                );
            }

            $encodedKey = $app['config']->get('document-vault.master_key');
            $masterKey = is_string($encodedKey) ? base64_decode($encodedKey, true) : false;

            if ($masterKey === false) {
                throw new \RuntimeException('DOCUMENT_VAULT_MASTER_KEY must be valid base64.');
            }

            return new LocalKeyProvider($masterKey);
        });

        $this->app->singleton(DocumentStorage::class, function ($app): DocumentStorage {
            return new DocumentStorage($app->make(FilesystemFactory::class));
        });

        $this->app->singleton(DocumentVault::class);

        $this->app->singleton(DocumentUploader::class, function ($app): DocumentUploader {
            return new DocumentUploader(
                $app->make(Encryptor::class),
                $app->make(KeyProvider::class),
                $app->make(DocumentStorage::class),
                $app->make(ConnectionResolverInterface::class),
                $app->make(AuditRecorder::class),
                (int) $app['config']->get('document-vault.max_plaintext_bytes', 10 * 1024 * 1024),
            );
        });

        $this->app->singleton(DocumentLifecycle::class, function ($app): DocumentLifecycle {
            return new DocumentLifecycle(
                $app->make(DocumentStorage::class),
                $app->make(AuditRecorder::class),
            );
        });

        $this->app->singleton(DocumentDownloader::class, function ($app): DocumentDownloader {
            return new DocumentDownloader(
                $app->make(DocumentAuthorizer::class),
                $app->make(Encryptor::class),
                $app->make(KeyProvider::class),
                $app->make(DocumentStorage::class),
                $app->make(AuditRecorder::class),
            );
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/document-vault.php' => config_path('document-vault.php'),
        ], 'document-vault-config');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
